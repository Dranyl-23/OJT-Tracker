<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CalendarOverride;
use App\Models\OjtPolicy;
use App\Models\OjtTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Builds server-authoritative weekly rendered-vs-target, regular/overtime split,
 * and punctuality trend datasets from completed attendance records (in integer minutes).
 */
class OjtAnalyticsService
{
    private const MAX_DASHBOARD_WEEKS = 8;

    private const MAX_REPORT_WEEKS = 16;

    private const MAX_RECENT_SESSIONS = 14;

    public function __construct(
        private readonly DutyHoursCalculatorService $calculator,
    ) {}

    /**
     * Build trailing weekly + split + punctuality analytics for the active term on Dashboard.
     *
     * @return array<string, mixed>
     */
    public function forDashboard(User $user, ?OjtTerm $term, OjtPolicy $policy): array
    {
        $timezone = $this->calculator->timezone($policy);
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $records = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->with('policy')
            ->orderBy('attendance_date')
            ->orderBy('time_in_at')
            ->get();

        $latestRecordDate = $records->last()?->attendance_date?->toDateString();
        $anchorEnd = $latestRecordDate !== null && $latestRecordDate > $today->toDateString()
            ? CarbonImmutable::parse($latestRecordDate, $timezone)->startOfDay()
            : $today;
        // Include full current/latest Mon–Sun week so weekly target aligns with each week's date label.
        $endDate = $anchorEnd->endOfWeek(CarbonInterface::SUNDAY);

        $earliestDate = $endDate->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::MAX_DASHBOARD_WEEKS - 1);
        $firstRecordDate = $records->first()?->attendance_date?->toDateString();
        $policyStartDate = $policy->start_date?->format('Y-m-d');

        $anchorDate = null;
        if ($firstRecordDate !== null && $policyStartDate !== null) {
            $anchorDate = min($firstRecordDate, $policyStartDate);
        } else {
            $anchorDate = $firstRecordDate ?? $policyStartDate;
        }

        if ($anchorDate !== null) {
            $anchorMonday = CarbonImmutable::parse($anchorDate, $timezone)->startOfDay()->startOfWeek(CarbonInterface::MONDAY);
            if ($anchorMonday->greaterThan($earliestDate)) {
                $earliestDate = $anchorMonday;
            }
        }

        if ($earliestDate->greaterThan($endDate)) {
            $earliestDate = $endDate->startOfWeek(CarbonInterface::MONDAY);
        }

        $windowRecords = $records->filter(
            fn (AttendanceRecord $record) => $record->attendance_date->format('Y-m-d') >= $earliestDate->toDateString(),
        );

        $weeklyWindow = $this->buildWeeks(
            $user,
            $term,
            $policy,
            $earliestDate->toDateString(),
            $endDate->toDateString(),
            $windowRecords,
            self::MAX_DASHBOARD_WEEKS,
            respectPolicyStart: true,
        );

        return $this->assemble($records, $policy, $weeklyWindow, $this->calculator->scheduledDailyMinutes($policy));
    }

    /**
     * Build report-period analytics reusing the already fetched completed AttendanceRecord collection.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array<string, mixed>
     */
    public function forRange(
        User $user,
        ?OjtTerm $term,
        OjtPolicy $policy,
        string $from,
        string $to,
        Collection $records,
    ): array {
        $weekly = $this->buildWeeks(
            $user,
            $term,
            $policy,
            $from,
            $to,
            $records,
            self::MAX_REPORT_WEEKS,
            respectPolicyStart: false,
        );

        return $this->assemble($records, $policy, $weekly, $this->calculator->scheduledDailyMinutes($policy));
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @param  array<int, array<string, mixed>>  $weeks
     * @return array<string, mixed>
     */
    private function assemble(Collection $records, OjtPolicy $fallbackPolicy, array $weeks, int $scheduledDailyMinutes): array
    {
        $sessions = $records->count();
        $regularMinutes = (int) $records->sum('regular_minutes');
        $overtimeMinutes = (int) $records->sum('overtime_minutes');
        $renderedMinutes = (int) $records->sum('rendered_minutes');
        $breakMinutes = (int) $records->sum('break_minutes');
        $lateSessions = $records->where('is_late', true)->count();
        $onTimeSessions = max(0, $sessions - $lateSessions);

        $totalLateDelay = 0;
        $sessionPoints = [];

        foreach ($records as $record) {
            $recordPolicy = $record->policy ?? $fallbackPolicy;
            $dateString = $record->attendance_date->format('Y-m-d');
            $timezone = $this->calculator->timezone($recordPolicy);
            $lateMinutes = $record->is_late
                ? $this->calculator->minutesPastShiftStart($recordPolicy, $record->time_in_at, $dateString)
                : 0;

            if ($record->is_late) {
                $totalLateDelay += $lateMinutes;
            }

            $sessionPoints[] = [
                'id' => $record->id,
                'date' => $dateString,
                'time_in' => $record->time_in_at->setTimezone($timezone)->format('H:i'),
                'rendered_minutes' => (int) $record->rendered_minutes,
                'regular_minutes' => (int) $record->regular_minutes,
                'overtime_minutes' => (int) $record->overtime_minutes,
                'is_late' => (bool) $record->is_late,
                'late_minutes' => $lateMinutes,
            ];
        }

        $streak = 0;
        foreach (array_reverse($sessionPoints) as $point) {
            if ($point['is_late']) {
                break;
            }
            $streak++;
        }

        $regularPercent = $renderedMinutes > 0 ? round(($regularMinutes / $renderedMinutes) * 100, 1) : 0.0;
        $overtimePercent = $renderedMinutes > 0 ? round(max(0, 100 - $regularPercent), 1) : 0.0;

        return [
            'scheduled_daily_minutes' => $scheduledDailyMinutes,
            'has_target_schedule' => $scheduledDailyMinutes > 0 && count($fallbackPolicy->workdays ?? []) > 0,
            'weeks' => $weeks,
            'split' => [
                'rendered_minutes' => $renderedMinutes,
                'regular_minutes' => $regularMinutes,
                'overtime_minutes' => $overtimeMinutes,
                'break_minutes' => $breakMinutes,
                'regular_percent' => $regularPercent,
                'overtime_percent' => $overtimePercent,
            ],
            'punctuality' => [
                'sessions' => $sessions,
                'on_time_sessions' => $onTimeSessions,
                'late_sessions' => $lateSessions,
                'on_time_percent' => $sessions > 0 ? round(($onTimeSessions / $sessions) * 100, 1) : 0.0,
                'avg_late_minutes' => $lateSessions > 0 ? (int) round($totalLateDelay / $lateSessions) : 0,
                'current_streak' => $streak,
                'recent_sessions' => array_slice($sessionPoints, -self::MAX_RECENT_SESSIONS),
            ],
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array<int, array<string, mixed>>
     */
    private function buildWeeks(
        User $user,
        ?OjtTerm $term,
        OjtPolicy $policy,
        string $from,
        string $to,
        Collection $records,
        int $maxWeeks,
        bool $respectPolicyStart,
    ): array {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();
        if ($start->greaterThan($end)) {
            return [];
        }

        $firstMonday = $start->startOfWeek(CarbonInterface::MONDAY);
        $lastMonday = $end->startOfWeek(CarbonInterface::MONDAY);
        $totalSpanWeeks = (int) floor($firstMonday->diffInDays($lastMonday) / 7) + 1;

        if ($totalSpanWeeks > $maxWeeks) {
            $firstMonday = $lastMonday->subWeeks($maxWeeks - 1);
            if ($firstMonday->greaterThan($start)) {
                $start = $firstMonday;
            }
        }

        $excludedDates = CalendarOverride::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->whereBetween('override_date', [$start->toDateString(), $end->toDateString()])
            ->pluck('override_date')
            ->map(fn ($date) => $date->format('Y-m-d'))
            ->flip()
            ->all();

        $dailyTarget = $this->calculator->scheduledDailyMinutes($policy);
        $workdays = array_values(array_map('intval', $policy->workdays ?? []));
        $policyStartString = $respectPolicyStart ? $policy->start_date?->format('Y-m-d') : null;

        /** @var Collection<string, Collection<int, AttendanceRecord>> $byWeek */
        $byWeek = $records->groupBy(function (AttendanceRecord $record): string {
            return CarbonImmutable::parse($record->attendance_date->format('Y-m-d'))
                ->startOfWeek(CarbonInterface::MONDAY)
                ->toDateString();
        });

        $weeks = [];
        for ($cursor = $firstMonday; ! $cursor->greaterThan($lastMonday); $cursor = $cursor->addWeek()) {
            $weekStart = $cursor;
            $weekEnd = $cursor->endOfWeek(CarbonInterface::SUNDAY);
            $effectiveStart = $weekStart->greaterThan($start) ? $weekStart : $start;
            $effectiveEnd = $weekEnd->lessThan($end) ? $weekEnd : $end;

            $scheduledWorkdays = 0;
            if ($dailyTarget > 0 && $workdays !== []) {
                for ($day = $effectiveStart; ! $day->greaterThan($effectiveEnd); $day = $day->addDay()) {
                    $dayString = $day->toDateString();
                    if ($policyStartString !== null && $dayString < $policyStartString) {
                        continue;
                    }
                    if (in_array($day->isoWeekday(), $workdays, true) && ! isset($excludedDates[$dayString])) {
                        $scheduledWorkdays++;
                    }
                }
            }

            $targetMinutes = $scheduledWorkdays * $dailyTarget;
            $weekKey = $weekStart->toDateString();
            $weekRecords = $byWeek->get($weekKey, collect());

            $rendered = 0;
            $regular = 0;
            $overtime = 0;
            $lateCount = 0;
            $lateDelayTotal = 0;

            foreach ($weekRecords as $record) {
                $rendered += (int) $record->rendered_minutes;
                $regular += (int) $record->regular_minutes;
                $overtime += (int) $record->overtime_minutes;
                if ($record->is_late) {
                    $lateCount++;
                    $recordPolicy = $record->policy ?? $policy;
                    $lateDelayTotal += $this->calculator->minutesPastShiftStart(
                        $recordPolicy,
                        $record->time_in_at,
                        $record->attendance_date->format('Y-m-d'),
                    );
                }
            }

            $sessionCount = $weekRecords->count();
            $onTimeCount = max(0, $sessionCount - $lateCount);

            $sameMonth = $weekStart->format('M') === $weekEnd->format('M');
            $rangeLabel = $sameMonth
                ? $weekStart->format('M j').'–'.$weekEnd->format('j')
                : $weekStart->format('M j').'–'.$weekEnd->format('M j');

            $weeks[] = [
                'week_start' => $weekStart->toDateString(),
                'week_end' => $weekEnd->toDateString(),
                'short_label' => $weekStart->format('M j'),
                'label' => $rangeLabel,
                'target_minutes' => $targetMinutes,
                'rendered_minutes' => $rendered,
                'regular_minutes' => $regular,
                'overtime_minutes' => $overtime,
                'scheduled_workdays' => $scheduledWorkdays,
                'sessions' => $sessionCount,
                'on_time_sessions' => $onTimeCount,
                'late_sessions' => $lateCount,
                'avg_late_minutes' => $lateCount > 0 ? (int) round($lateDelayTotal / $lateCount) : 0,
                'attainment_percent' => $targetMinutes > 0 ? round(($rendered / $targetMinutes) * 100, 1) : 0.0,
                'punctuality_percent' => $sessionCount > 0 ? round(($onTimeCount / $sessionCount) * 100, 1) : null,
            ];
        }

        return $weeks;
    }
}
