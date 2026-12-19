<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\OjtTerm;
use App\Models\User;

/**
 * Builds attendance reports from completed records only. Open sessions are never included.
 */
class AttendanceReportService
{
    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly DutyHoursCalculatorService $calculator,
        private readonly OjtAnalyticsService $analytics = new OjtAnalyticsService(new DutyHoursCalculatorService),
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user, string $from, string $to, ?OjtTerm $term = null): array
    {
        $policy = $this->policies->activeFor($user, $term);
        $timezone = $this->calculator->timezone($policy);

        $records = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->whereBetween('attendance_date', [$from, $to])
            ->with(['breaks', 'policy'])
            ->orderBy('attendance_date')
            ->orderBy('time_in_at')
            ->get();

        $rows = $records->map(fn (AttendanceRecord $record) => [
            'id' => $record->id,
            'date' => $record->attendance_date->format('Y-m-d'),
            'time_in' => $record->time_in_at->setTimezone($timezone)->format('Y-m-d H:i'),
            'time_out' => $record->time_out_at?->setTimezone($timezone)->format('Y-m-d H:i'),
            'gross_minutes' => (int) $record->gross_minutes,
            'break_minutes' => (int) $record->break_minutes,
            'rendered_minutes' => (int) $record->rendered_minutes,
            'regular_minutes' => (int) $record->regular_minutes,
            'overtime_minutes' => (int) $record->overtime_minutes,
            'is_late' => (bool) $record->is_late,
            'is_self_corrected' => (bool) $record->is_self_corrected,
            'verification_status' => $record->verification_status,
            'policy_version' => $record->policy?->version,
        ])->all();

        $totals = [
            'sessions' => count($rows),
            'gross_minutes' => 0,
            'break_minutes' => 0,
            'rendered_minutes' => 0,
            'regular_minutes' => 0,
            'overtime_minutes' => 0,
            'late_sessions' => 0,
            'self_corrected_sessions' => 0,
        ];

        foreach ($rows as $row) {
            $totals['gross_minutes'] += $row['gross_minutes'];
            $totals['break_minutes'] += $row['break_minutes'];
            $totals['rendered_minutes'] += $row['rendered_minutes'];
            $totals['regular_minutes'] += $row['regular_minutes'];
            $totals['overtime_minutes'] += $row['overtime_minutes'];
            $totals['late_sessions'] += $row['is_late'] ? 1 : 0;
            $totals['self_corrected_sessions'] += $row['is_self_corrected'] ? 1 : 0;
        }

        $totals['activities_logged'] = ActivityLog::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->whereBetween('log_date', [$from, $to])
            ->count();

        return [
            'term_id' => $term?->id,
            'term_name' => $term?->name,
            'from' => $from,
            'to' => $to,
            'timezone' => $policy->timezone,
            'generated_at' => now('UTC')->toIso8601ZuluString(),
            'totals' => $totals,
            'analytics' => $this->analytics->forRange($user, $term, $policy, $from, $to, $records),
            'rows' => $rows,
        ];
    }
}
