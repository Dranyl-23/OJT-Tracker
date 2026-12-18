<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\OjtPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;

class OjtProgressService
{
    private const WORKDAY_LABELS = [
        1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun',
    ];

    public function __construct(private readonly OjtPolicyService $policies) {}

    /**
     * Aggregate progress for a user. Rendered totals include completed sessions only.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $policy = $this->policies->activeFor($user);

        $totals = AttendanceRecord::query()
            ->where('user_id', $user->id)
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

        $required = (int) $policy->required_minutes;
        $rendered = (int) $totals->rendered_minutes;
        $remaining = max(0, $required - $rendered);
        $excess = max(0, $rendered - $required);
        $percent = $required > 0 ? round(min(1, $rendered / $required) * 100, 1) : 0.0;

        return [
            'policy' => $policy,
            'required_minutes' => $required,
            'rendered_minutes' => $rendered,
            'remaining_minutes' => $remaining,
            'excess_minutes' => $excess,
            'progress_percent' => $percent,
            'regular_minutes' => (int) $totals->regular_minutes,
            'overtime_minutes' => (int) $totals->overtime_minutes,
            'gross_minutes' => (int) $totals->gross_minutes,
            'break_minutes' => (int) $totals->break_minutes,
            'net_minutes' => (int) $totals->net_minutes,
            'sessions' => (int) $totals->sessions,
            'late_sessions' => (int) $totals->late_sessions,
            'self_corrected_sessions' => (int) $totals->self_corrected_sessions,
            'estimate' => $this->estimate($policy, $remaining),
        ];
    }

    /**
     * Project a completion date from the active schedule. Never promises a date without sufficient data.
     *
     * @return array<string, mixed>
     */
    public function estimate(OjtPolicy $policy, int $remainingMinutes): array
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

        $startMinutes = $this->toMinutesFromMidnight($policy->shift_start);
        $endMinutes = $this->toMinutesFromMidnight($policy->shift_end);
        $shiftMinutes = $endMinutes <= $startMinutes
            ? (1440 - $startMinutes) + $endMinutes
            : $endMinutes - $startMinutes;

        $deduction = 0;
        if ($policy->break_policy === 'fixed' && $policy->breaks_deductible) {
            $deduction = min((int) $policy->fixed_break_minutes, $shiftMinutes);
        }

        $perDay = $shiftMinutes - $deduction;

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

        for ($guard = 0; $guard < 3660; $guard++) {
            if (in_array($cursor->isoWeekday(), $workdays, true)) {
                $found++;
                if ($found >= $workdaysNeeded) {
                    break;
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

        return [
            'available' => true,
            'already_met' => false,
            'projected_date' => $cursor->toDateString(),
            'minutes_per_day' => $perDay,
            'workdays_needed' => $workdaysNeeded,
            'assumptions' => [
                'Counts '.$workdaysNeeded.' scheduled working day(s) of '.$perDayLabel.' each (shift length minus fixed deductible break).',
                'Assumes you work every scheduled day ('.implode(', ', $labels).') with no absences, holidays, or extra overtime.',
                'Projects from '.$firstProjectedDay->toDateString().' and uses policy version v'.$policy->version.'.',
                'Public holidays and company closures are not reserved; actual completion may be later.',
            ],
        ];
    }

    private function toMinutesFromMidnight(string $time): int
    {
        [$hours, $minutes] = array_pad(array_map('intval', explode(':', $time)), 2, 0);

        return ($hours * 60) + $minutes;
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
