<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\CalendarOverride;
use App\Models\DtrVerificationRequest;
use App\Models\OjtTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Builds attendance reports from completed records only. Open sessions are never included.
 */
class AttendanceReportService
{
    public const TEMPLATE_STANDARD = 'standard';

    public const TEMPLATE_PH_DTR = 'ph_dtr';

    public const TEMPLATE_NARRATIVE = 'narrative';

    public const TEMPLATE_COMBINED = 'combined';

    /** @var list<string> */
    public const PDF_TEMPLATES = [
        self::TEMPLATE_STANDARD,
        self::TEMPLATE_PH_DTR,
        self::TEMPLATE_NARRATIVE,
        self::TEMPLATE_COMBINED,
    ];

    private const MAX_FULL_CALENDAR_DTR_DAYS = 62;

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

        $records = $this->completedRecordsInRange($user, $from, $to, $term);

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
            'verified_at' => $record->verified_at?->toIso8601ZuluString(),
            'verification_reference' => $record->verification_status === 'verified'
                ? $record->verificationRequest?->reference_code
                : null,
            'policy_version' => $record->policy?->version,
        ])->all();

        $totals = $this->computeTotals($rows);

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
            'verification' => $this->buildVerificationSummary($records, $timezone),
            'analytics' => $this->analytics->forRange($user, $term, $policy, $from, $to, $records),
            'rows' => $rows,
        ];
    }

    /**
     * Build structured data for Philippine DTR (AM/PM) and/or Weekly Narrative Journal PDF templates.
     *
     * @return array<string, mixed>
     */
    public function documentPacket(User $user, string $from, string $to, ?OjtTerm $term = null): array
    {
        $records = $this->completedRecordsInRange($user, $from, $to, $term);

        return $this->documentPacketForRecords($user, $from, $to, $term, $records);
    }

    /**
     * Build a structured PH DTR + Weekly Narrative packet for a specific collection of completed records.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array<string, mixed>
     */
    public function documentPacketForRecords(
        User $user,
        string $from,
        string $to,
        ?OjtTerm $term,
        Collection $records,
    ): array {
        $policy = $this->policies->activeFor($user, $term);
        $timezone = $this->calculator->timezone($policy);

        $summaryRows = $records->map(fn (AttendanceRecord $record) => [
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

        $totals = $this->computeTotals($summaryRows);

        $overridesByDate = CalendarOverride::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->whereBetween('override_date', [$from, $to])
            ->get()
            ->keyBy(fn (CalendarOverride $override) => $override->override_date->format('Y-m-d'));

        $activities = ActivityLog::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->whereBetween('log_date', [$from, $to])
            ->with('attendanceRecord')
            ->orderBy('log_date')
            ->orderBy('id')
            ->get();

        $totals['activities_logged'] = $activities->count();

        $recordsByDate = $records->groupBy(fn (AttendanceRecord $record) => $record->attendance_date->format('Y-m-d'));
        $activitiesByDate = $activities->groupBy(fn (ActivityLog $activity) => $activity->log_date->format('Y-m-d'));

        $fromDate = CarbonImmutable::parse($from, 'UTC');
        $toDate = CarbonImmutable::parse($to, 'UTC');
        $spanDays = $fromDate->diffInDays($toDate) + 1;
        $condensed = $spanDays > self::MAX_FULL_CALENDAR_DTR_DAYS;

        if ($condensed) {
            $datesToRender = collect()
                ->merge($recordsByDate->keys())
                ->merge($overridesByDate->keys())
                ->unique()
                ->sort()
                ->values();
        } else {
            $datesToRender = collect();
            for ($cursor = $fromDate; $cursor->lessThanOrEqualTo($toDate); $cursor = $cursor->addDay()) {
                $datesToRender->push($cursor->format('Y-m-d'));
            }
        }

        $workdays = $policy->workdays ?? [];
        $daysPresent = 0;
        $dtrDays = [];

        foreach ($datesToRender as $dateKey) {
            /** @var Collection<int, AttendanceRecord> $dayRecords */
            $dayRecords = $recordsByDate->get($dateKey, collect())->values();
            /** @var CalendarOverride|null $override */
            $override = $overridesByDate->get($dateKey);
            $dayActivities = $activitiesByDate->get($dateKey, collect());

            $dateObj = CarbonImmutable::parse($dateKey, 'UTC');
            $isScheduledWorkday = in_array($dateObj->dayOfWeekIso, $workdays, true);

            $split = $this->splitDayAttendance($dayRecords, $timezone, $override, $isScheduledWorkday, $dayActivities->count());
            if ($dayRecords->isNotEmpty()) {
                $daysPresent++;
            }

            $dtrDays[] = [
                'date' => $dateKey,
                'day_num' => $dateObj->format('j'),
                'day_short' => $dateObj->format('D'),
                'am_in' => $split['am_in'],
                'am_out' => $split['am_out'],
                'pm_in' => $split['pm_in'],
                'pm_out' => $split['pm_out'],
                'rendered_minutes' => $split['rendered_minutes'],
                'regular_minutes' => $split['regular_minutes'],
                'overtime_minutes' => $split['overtime_minutes'],
                'break_minutes' => $split['break_minutes'],
                'remarks' => $split['remarks'],
                'is_weekend' => ! $isScheduledWorkday,
                'has_sessions' => $dayRecords->isNotEmpty(),
                'has_override' => $override !== null,
            ];
        }

        $narrative = $this->buildWeeklyNarrative($activities, $recordsByDate, $fromDate, $toDate);

        $loggedCumulativeMinutes = (int) AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->sum('rendered_minutes');
        $priorMinutes = (int) ($policy->prior_rendered_minutes ?? 0);

        return [
            'term_id' => $term?->id,
            'term_name' => $term?->name,
            'required_minutes' => (int) $policy->required_minutes,
            'prior_rendered_minutes' => $priorMinutes,
            'logged_cumulative_minutes' => $loggedCumulativeMinutes,
            'cumulative_rendered_minutes' => $loggedCumulativeMinutes + $priorMinutes,
            'from' => $from,
            'to' => $to,
            'cutoff_label' => $this->cutoffLabel($fromDate, $toDate),
            'timezone' => $policy->timezone,
            'generated_at' => now('UTC')->toIso8601ZuluString(),
            'totals' => array_merge($totals, [
                'days_present' => $daysPresent,
                'span_days' => $spanDays,
                'condensed' => $condensed,
            ]),
            'verification' => $this->buildVerificationSummary($records, $timezone),
            'dtr_days' => $dtrDays,
            'narrative_weeks' => $narrative['weeks'],
            'narrative_totals' => $narrative['totals'],
        ];
    }

    /**
     * @return Collection<int, AttendanceRecord>
     */
    private function completedRecordsInRange(User $user, string $from, string $to, ?OjtTerm $term): Collection
    {
        return AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->whereBetween('attendance_date', [$from, $to])
            ->with(['breaks', 'policy', 'verificationRequest'])
            ->orderBy('attendance_date')
            ->orderBy('time_in_at')
            ->get();
    }

    /**
     * Summarize supervisor digital sign-off status for a set of completed sessions.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array{
     *     state: string,
     *     verified_sessions: int,
     *     total_sessions: int,
     *     certificates: list<array{
     *         reference_code: string,
     *         reviewer_name: string|null,
     *         reviewer_title: string|null,
     *         reviewer_remarks: string|null,
     *         reviewed_at: string|null,
     *         reviewed_at_local: string|null
     *     }>
     * }
     */
    private function buildVerificationSummary(Collection $records, \DateTimeZone|string $timezone): array
    {
        $total = $records->count();
        $verifiedRecords = $records->filter(
            static fn (AttendanceRecord $record): bool => $record->verification_status === 'verified',
        );
        $verifiedCount = $verifiedRecords->count();

        $state = 'unverified';
        if ($total > 0 && $verifiedCount === $total) {
            $state = 'verified';
        } elseif ($verifiedCount > 0) {
            $state = 'partial';
        }

        $certificates = $verifiedRecords
            ->map(static fn (AttendanceRecord $record): ?DtrVerificationRequest => $record->verificationRequest)
            ->filter(static fn (?DtrVerificationRequest $req): bool => $req !== null && $req->status === DtrVerificationRequest::STATUS_APPROVED)
            ->unique('id')
            ->sortByDesc('reviewed_at')
            ->values()
            ->map(static fn (DtrVerificationRequest $req): array => [
                'reference_code' => $req->reference_code,
                'reviewer_name' => $req->reviewer_name,
                'reviewer_title' => $req->reviewer_title,
                'reviewer_remarks' => $req->reviewer_remarks,
                'reviewed_at' => $req->reviewed_at?->toIso8601ZuluString(),
                'reviewed_at_local' => $req->reviewed_at?->setTimezone($timezone)->format('M j, Y g:i A T'),
            ])
            ->all();

        return [
            'state' => $state,
            'verified_sessions' => $verifiedCount,
            'total_sessions' => $total,
            'certificates' => $certificates,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function computeTotals(array $rows): array
    {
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

        return $totals;
    }

    /**
     * Derive honest AM/PM columns from actual sessions and recorded manual breaks.
     * Fixed-break single sessions preserve dashes instead of inventing break timestamps.
     *
     * @param  Collection<int, AttendanceRecord>  $dayRecords
     * @return array{
     *     am_in: string,
     *     am_out: string,
     *     pm_in: string,
     *     pm_out: string,
     *     rendered_minutes: int,
     *     regular_minutes: int,
     *     overtime_minutes: int,
     *     break_minutes: int,
     *     remarks: string
     * }
     */
    private function splitDayAttendance(
        Collection $dayRecords,
        \DateTimeZone $timezone,
        ?CalendarOverride $override,
        bool $isScheduledWorkday,
        int $activityCount,
    ): array {
        $amIn = '—';
        $amOut = '—';
        $pmIn = '—';
        $pmOut = '—';
        $rendered = 0;
        $regular = 0;
        $overtime = 0;
        $breakMinutes = 0;
        $remarkParts = [];

        if ($override !== null) {
            $overrideLabel = ucfirst($override->type);
            if (filled($override->label)) {
                $overrideLabel .= ': '.$override->label;
            }
            $remarkParts[] = $overrideLabel;
        }

        if ($dayRecords->isEmpty()) {
            if ($override === null && ! $isScheduledWorkday) {
                $remarkParts[] = 'Rest day';
            }
            if ($activityCount > 0) {
                $remarkParts[] = $activityCount.' journal entr'.($activityCount === 1 ? 'y' : 'ies');
            }

            return [
                'am_in' => $amIn,
                'am_out' => $amOut,
                'pm_in' => $pmIn,
                'pm_out' => $pmOut,
                'rendered_minutes' => 0,
                'regular_minutes' => 0,
                'overtime_minutes' => 0,
                'break_minutes' => 0,
                'remarks' => implode(' · ', $remarkParts),
            ];
        }

        foreach ($dayRecords as $record) {
            $rendered += (int) $record->rendered_minutes;
            $regular += (int) $record->regular_minutes;
            $overtime += (int) $record->overtime_minutes;
            $breakMinutes += (int) $record->break_minutes;
        }

        if ($dayRecords->count() >= 2) {
            $first = $dayRecords[0];
            $second = $dayRecords[1];

            $amIn = $first->time_in_at->setTimezone($timezone)->format('h:i A');
            $amOut = $first->time_out_at?->setTimezone($timezone)->format('h:i A') ?? '—';
            $pmIn = $second->time_in_at->setTimezone($timezone)->format('h:i A');
            $pmOut = $second->time_out_at?->setTimezone($timezone)->format('h:i A') ?? '—';

            if ($dayRecords->count() > 2) {
                $extra = $dayRecords->count() - 2;
                $remarkParts[] = "+{$extra} session".($extra === 1 ? '' : 's');
            }
        } else {
            /** @var AttendanceRecord $only */
            $only = $dayRecords->first();
            $inLocal = $only->time_in_at->setTimezone($timezone);
            $outLocal = $only->time_out_at?->setTimezone($timezone);

            $completedBreak = $only->breaks
                ->filter(fn ($b) => $b->break_start_at !== null && $b->break_end_at !== null)
                ->sortBy('break_start_at')
                ->first();

            if ($completedBreak !== null && $outLocal !== null) {
                $amIn = $inLocal->format('h:i A');
                $amOut = $completedBreak->break_start_at->setTimezone($timezone)->format('h:i A');
                $pmIn = $completedBreak->break_end_at->setTimezone($timezone)->format('h:i A');
                $pmOut = $outLocal->format('h:i A');
            } elseif ($outLocal !== null) {
                $crossesMidnight = $outLocal->format('Y-m-d') !== $inLocal->format('Y-m-d');
                $inHm = $inLocal->format('H:i');
                $outHm = $outLocal->format('H:i');

                if (! $crossesMidnight && $inHm < '12:00' && $outHm <= '13:00') {
                    $amIn = $inLocal->format('h:i A');
                    $amOut = $outLocal->format('h:i A');
                } elseif (! $crossesMidnight && $inHm >= '12:00') {
                    $pmIn = $inLocal->format('h:i A');
                    $pmOut = $outLocal->format('h:i A');
                } else {
                    $amIn = $inLocal->format('h:i A');
                    $pmOut = $outLocal->format('h:i A').($crossesMidnight ? ' (+1d)' : '');
                }
            }
        }

        if ($breakMinutes > 0 && $dayRecords->count() === 1 && $dayRecords->first()->breaks->isEmpty()) {
            $remarkParts[] = "{$breakMinutes}m break deducted";
        }
        if ($dayRecords->contains(fn (AttendanceRecord $record) => (bool) $record->is_late)) {
            $remarkParts[] = 'Late';
        }
        $selfCorrectedRecords = $dayRecords->filter(fn (AttendanceRecord $record) => (bool) $record->is_self_corrected);
        if ($selfCorrectedRecords->isNotEmpty()) {
            $allSelfCorrectedVerified = $selfCorrectedRecords->every(
                fn (AttendanceRecord $record): bool => $record->verification_status === 'verified',
            );
            $remarkParts[] = $allSelfCorrectedVerified ? 'Self-corrected (Verified)' : 'Self-corrected (Unverified)';
        }

        return [
            'am_in' => $amIn,
            'am_out' => $amOut,
            'pm_in' => $pmIn,
            'pm_out' => $pmOut,
            'rendered_minutes' => $rendered,
            'regular_minutes' => $regular,
            'overtime_minutes' => $overtime,
            'break_minutes' => $breakMinutes,
            'remarks' => implode(' · ', $remarkParts),
        ];
    }

    /**
     * @param  Collection<int, ActivityLog>  $activities
     * @param  Collection<string, Collection<int, AttendanceRecord>>  $recordsByDate
     * @return array{
     *     weeks: list<array<string, mixed>>,
     *     totals: array{weeks: int, entries: int, informative_minutes: int}
     * }
     */
    private function buildWeeklyNarrative(
        Collection $activities,
        Collection $recordsByDate,
        CarbonImmutable $fromDate,
        CarbonImmutable $toDate,
    ): array {
        if ($activities->isEmpty()) {
            return [
                'weeks' => [],
                'totals' => [
                    'weeks' => 0,
                    'entries' => 0,
                    'informative_minutes' => 0,
                ],
            ];
        }

        $grouped = $activities->groupBy(function (ActivityLog $activity): string {
            return CarbonImmutable::parse($activity->log_date->format('Y-m-d'), 'UTC')
                ->startOfWeek(CarbonInterface::MONDAY)
                ->format('Y-m-d');
        });

        $weeks = [];
        $weekNumber = 1;
        $informativeTotal = 0;

        foreach ($grouped->keys()->sort() as $weekStartKey) {
            /** @var Collection<int, ActivityLog> $weekItems */
            $weekItems = $grouped->get($weekStartKey);
            $monday = CarbonImmutable::parse($weekStartKey, 'UTC');
            $sunday = $monday->endOfWeek(CarbonInterface::SUNDAY);
            $displayStart = $monday->lessThan($fromDate) ? $fromDate : $monday;
            $displayEnd = $sunday->greaterThan($toDate) ? $toDate : $sunday;

            $weekRenderedMinutes = 0;
            for ($c = $displayStart; $c->lessThanOrEqualTo($displayEnd); $c = $c->addDay()) {
                $dayRecs = $recordsByDate->get($c->format('Y-m-d'), collect());
                foreach ($dayRecs as $record) {
                    $weekRenderedMinutes += (int) $record->rendered_minutes;
                }
            }

            $weekInformative = 0;
            $entries = [];

            foreach ($weekItems as $item) {
                $dur = $item->duration_minutes !== null ? (int) $item->duration_minutes : null;
                if ($dur !== null) {
                    $weekInformative += $dur;
                    $informativeTotal += $dur;
                }

                $entryDate = CarbonImmutable::parse($item->log_date->format('Y-m-d'), 'UTC');
                $linkedRendered = $item->attendanceRecord?->rendered_minutes;

                $entries[] = [
                    'date' => $entryDate->format('Y-m-d'),
                    'day_short' => $entryDate->format('D'),
                    'title' => $item->title,
                    'description' => $item->description,
                    'duration_minutes' => $dur,
                    'linked_session_minutes' => $linkedRendered !== null ? (int) $linkedRendered : null,
                ];
            }

            $weeks[] = [
                'number' => $weekNumber++,
                'label' => $displayStart->format('M j').' – '.$displayEnd->format('M j, Y'),
                'from' => $displayStart->format('Y-m-d'),
                'to' => $displayEnd->format('Y-m-d'),
                'rendered_minutes' => $weekRenderedMinutes,
                'informative_minutes' => $weekInformative,
                'entries' => $entries,
            ];
        }

        return [
            'weeks' => $weeks,
            'totals' => [
                'weeks' => count($weeks),
                'entries' => $activities->count(),
                'informative_minutes' => $informativeTotal,
            ],
        ];
    }

    private function cutoffLabel(CarbonImmutable $fromDate, CarbonImmutable $toDate): string
    {
        if ($fromDate->format('Y-m') === $toDate->format('Y-m')) {
            $startDay = (int) $fromDate->format('j');
            $endDay = (int) $toDate->format('j');
            $monthEnd = (int) $fromDate->endOfMonth()->format('j');

            if ($startDay === 1 && $endDay === 15) {
                return '1st Half Cutoff (1–15 '.$fromDate->format('M Y').')';
            }
            if ($startDay === 16 && $endDay === $monthEnd) {
                return '2nd Half Cutoff (16–'.$monthEnd.' '.$fromDate->format('M Y').')';
            }
            if ($startDay === 1 && $endDay === $monthEnd) {
                return 'Full Month ('.$fromDate->format('F Y').')';
            }
        }

        return $fromDate->format('M j, Y').' – '.$toDate->format('M j, Y');
    }
}
