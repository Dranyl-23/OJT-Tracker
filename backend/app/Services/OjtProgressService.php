<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CalendarOverride;
use App\Models\OjtPolicy;
use App\Models\OjtTerm;
use App\Models\User;
use Carbon\CarbonImmutable;

class OjtProgressService
{
    private const WORKDAY_LABELS = [
        1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun',
    ];

    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly DutyHoursCalculatorService $calculator = new DutyHoursCalculatorService,
        private readonly ProgressCacheService $cache = new ProgressCacheService,
    ) {}

    /**
     * Aggregate progress for a user/term. Rendered totals include completed sessions only.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user, ?OjtTerm $term = null): array
    {
        $policy = $this->policies->activeFor($user, $term);
        $termId = $term?->id;

        $totals = $this->cache->rememberTotals($user->id, $termId, function () use ($user, $term): array {
            $row = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
                ->where('status', AttendanceRecord::STATUS_COMPLETED)
                ->selectRaw('COUNT(*) as sessions')
                ->selectRaw('COALESCE(SUM(gross_minutes), 0) as gross_minutes')
                ->selectRaw('COALESCE(SUM(break_minutes), 0) as break_minutes')
                ->selectRaw('COALESCE(SUM(net_minutes), 0) as net_minutes')
                ->selectRaw('COALESCE(SUM(rendered_minutes), 0) as rendered_minutes')
                ->selectRaw('COALESCE(SUM(regular_minutes), 0) as regular_minutes')
                ->selectRaw('COALESCE(SUM(overtime_minutes), 0) as overtime_minutes')
                ->selectRaw('COALESCE(SUM(CASE WHEN is_late THEN 1 ELSE 0 END), 0) as late_sessions')
                ->selectRaw('COALESCE(SUM(CASE WHEN is_self_corrected THEN 1 ELSE 0 END), 0) as self_corrected_sessions')
                ->first();

            return [
                'sessions' => (int) ($row->sessions ?? 0),
                'gross_minutes' => (int) ($row->gross_minutes ?? 0),
                'break_minutes' => (int) ($row->break_minutes ?? 0),
                'net_minutes' => (int) ($row->net_minutes ?? 0),
                'rendered_minutes' => (int) ($row->rendered_minutes ?? 0),
                'regular_minutes' => (int) ($row->regular_minutes ?? 0),
                'overtime_minutes' => (int) ($row->overtime_minutes ?? 0),
                'late_sessions' => (int) ($row->late_sessions ?? 0),
                'self_corrected_sessions' => (int) ($row->self_corrected_sessions ?? 0),
            ];
        });

        $required = (int) $policy->required_minutes;
        $prior = (int) ($policy->prior_rendered_minutes ?? 0);
        $logged = $totals['rendered_minutes'];
        $rendered = $prior + $logged;
        $remaining = max(0, $required - $rendered);
        $excess = max(0, $rendered - $required);
        $percent = $required > 0 ? round(min(1, $rendered / $required) * 100, 1) : 0.0;

        $timezone = $this->safeTimezone($policy->timezone);
        $todayString = CarbonImmutable::now($timezone)->toDateString();

        $allOverrides = $this->cache->rememberOverrides($user->id, $termId, function () use ($user, $term): array {
            return CalendarOverride::query()
                ->where('user_id', $user->id)
                ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
                ->orderBy('override_date')
                ->get()
                ->mapWithKeys(fn (CalendarOverride $override) => [
                    $override->override_date->format('Y-m-d') => $override->label,
                ])
                ->all();
        });

        $excludedDates = array_filter(
            $allOverrides,
            fn (string $date): bool => $date >= $todayString,
            ARRAY_FILTER_USE_KEY,
        );

        return [
            'policy' => $policy,
            'required_minutes' => $required,
            'prior_rendered_minutes' => $prior,
            'logged_rendered_minutes' => $logged,
            'rendered_minutes' => $rendered,
            'remaining_minutes' => $remaining,
            'excess_minutes' => $excess,
            'progress_percent' => $percent,
            'regular_minutes' => $totals['regular_minutes'],
            'overtime_minutes' => $totals['overtime_minutes'],
            'gross_minutes' => $totals['gross_minutes'],
            'break_minutes' => $totals['break_minutes'],
            'net_minutes' => $totals['net_minutes'],
            'sessions' => $totals['sessions'],
            'late_sessions' => $totals['late_sessions'],
            'self_corrected_sessions' => $totals['self_corrected_sessions'],
            'estimate' => $this->estimate($policy, $remaining, $excludedDates),
        ];
    }

    /**
     * Project a completion date from the active schedule, skipping any user calendar
     * overrides (holidays, suspensions, leaves). Never promises a date without sufficient data.
     *
     * @param  array<string, string>  $excludedDates  Map of YYYY-MM-DD => label
     * @return array<string, mixed>
     */
    public function estimate(OjtPolicy $policy, int $remainingMinutes, array $excludedDates = []): array
    {
        if ($remainingMinutes <= 0) {
            return [
                'available' => true,
                'already_met' => true,
                'projected_date' => null,
                'minutes_per_day' => null,
                'workdays_needed' => 0,
                'assumptions' => [],
            ];
        }

        $workdays = array_values(array_map('intval', $policy->workdays ?? []));

        if (! $policy->shift_start || ! $policy->shift_end || $workdays === []) {
            return [
                'available' => false,
                'already_met' => false,
                'projected_date' => null,
                'minutes_per_day' => null,
                'workdays_needed' => null,
                'reason' => 'Add your shift start, shift end, and working days in Settings to project a completion date.',
                'assumptions' => [],
            ];
        }

        $perDay = $this->calculator->scheduledDailyMinutes($policy);

        if ($perDay <= 0) {
            return [
                'available' => false,
                'already_met' => false,
                'projected_date' => null,
                'minutes_per_day' => null,
                'workdays_needed' => null,
                'reason' => 'Your scheduled shift minus breaks leaves no countable minutes per day.',
                'assumptions' => [],
            ];
        }

        $timezone = $this->safeTimezone($policy->timezone);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $policyStart = CarbonImmutable::createFromFormat('Y-m-d', $policy->start_date->format('Y-m-d'), $timezone)?->startOfDay();
        $firstProjectedDay = $today->addDay();

        if ($policyStart && $policyStart->greaterThan($firstProjectedDay)) {
            $firstProjectedDay = $policyStart;
        }

        $workdaysNeeded = (int) ceil($remainingMinutes / $perDay);
        $cursor = $firstProjectedDay;
        $found = 0;
        $skippedOverrides = 0;

        for ($guard = 0; $guard < 3660; $guard++) {
            $dateString = $cursor->toDateString();
            if (in_array($cursor->isoWeekday(), $workdays, true)) {
                if (isset($excludedDates[$dateString])) {
                    $skippedOverrides++;
                } else {
                    $found++;
                    if ($found >= $workdaysNeeded) {
                        break;
                    }
                }
            }
            $cursor = $cursor->addDay();
        }

        if ($found < $workdaysNeeded) {
            return [
                'available' => false,
                'already_met' => false,
                'projected_date' => null,
                'minutes_per_day' => $perDay,
                'workdays_needed' => $workdaysNeeded,
                'reason' => 'The projection exceeds ten years with the current schedule; check your required hours and shift.',
                'assumptions' => [],
            ];
        }

        $labels = array_map(fn (int $day) => self::WORKDAY_LABELS[$day] ?? '?', $workdays);
        $perDayLabel = $this->formatMinutes($perDay);
        $assumptions = [
            'Counts '.$workdaysNeeded.' scheduled working day(s) of '.$perDayLabel.' each (shift length minus fixed deductible break).',
            'Assumes you work every scheduled day ('.implode(', ', $labels).') with no absences, holidays, or extra overtime.',
            'Projects from '.$firstProjectedDay->toDateString().' and uses policy version v'.$policy->version.'.',
        ];
        if ($skippedOverrides > 0) {
            $assumptions[] = 'Skips '.$skippedOverrides.' marked holiday / suspended-workday override(s) on your calendar.';
        } else {
            $assumptions[] = 'Unmarked public holidays and company closures are not reserved unless added on your Calendar.';
        }
        $priorMinutes = (int) ($policy->prior_rendered_minutes ?? 0);
        if ($priorMinutes > 0) {
            $assumptions[] = 'Includes '.$this->formatMinutes($priorMinutes).' of prior carried-over hours declared in policy v'.$policy->version.'.';
        }

        return [
            'available' => true,
            'already_met' => false,
            'projected_date' => $cursor->toDateString(),
            'minutes_per_day' => $perDay,
            'workdays_needed' => $workdaysNeeded,
            'skipped_overrides' => $skippedOverrides,
            'assumptions' => $assumptions,
        ];
    }

    private function safeTimezone(?string $timezone): string
    {
        if ($timezone && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            return $timezone;
        }

        return 'UTC';
    }

    private function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours === 0) {
            return $mins.'m';
        }

        return $mins === 0 ? $hours.'h' : $hours.'h '.$mins.'m';
    }
}
