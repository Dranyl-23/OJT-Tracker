<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\ActivityLog;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\OjtPolicy;
use App\Models\OjtTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    private readonly OjtTermService $terms;

    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly DutyHoursCalculatorService $calculator,
        private readonly AuditLogService $audit,
        ?OjtTermService $terms = null,
        private readonly ProgressCacheService $progressCache = new ProgressCacheService,
    ) {
        $this->terms = $terms ?? new OjtTermService;
    }

    /**
     * Start a new duty session. Exactly one open session per user is enforced under a row lock.
     */
    public function timeIn(User $user, ?OjtTerm $term = null): AttendanceRecord
    {
        $record = DB::transaction(function () use ($user, $term) {
            $this->lockUser($user);

            $targetTerm = $term ?? $this->terms->resolveForWrite($user);
            $this->terms->ensureWritable($targetTerm);

            $hasOpenSession = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->where('status', AttendanceRecord::STATUS_OPEN)
                ->exists();

            if ($hasOpenSession) {
                throw new ConflictException(
                    'already_timed_in',
                    'You already have an active duty session. Time out before timing in again.',
                );
            }

            $policy = $this->policies->activeFor($user, $targetTerm);
            $now = CarbonImmutable::now('UTC');
            $attendanceDate = $this->calculator->localDate($policy, $now);

            $record = AttendanceRecord::create([
                'user_id' => $user->id,
                'ojt_term_id' => $targetTerm->id,
                'ojt_policy_id' => $policy->id,
                'attendance_date' => $attendanceDate,
                'time_in_at' => $now,
                'status' => AttendanceRecord::STATUS_OPEN,
                'break_minutes' => 0,
                'is_late' => $this->calculator->isLate($policy, $now, $attendanceDate),
                'is_self_corrected' => false,
                'verification_status' => 'unverified',
            ]);

            $record->load('breaks', 'policy');
            $this->audit->log($user, 'attendance.time_in', $record, null, $this->snapshot($record));

            if (! $user->hasCompletedOnboarding()) {
                $user->forceFill(['onboarding_completed_at' => $now])->save();
            }

            return $record;
        });

        $this->progressCache->forget($user->id, $record->ojt_term_id);

        return $record;
    }

    /**
     * Complete the user's open duty session and persist authoritative calculated minutes.
     */
    public function timeOut(User $user, ?OjtTerm $term = null): AttendanceRecord
    {
        return $this->timeOutWithActivity($user, $term)['record'];
    }

    /**
     * Complete the open duty session and optionally create a linked informational ActivityLog
     * inside the same transaction.
     *
     * @param  array{activity_title?: ?string, activity_description?: ?string, remarks?: ?string}  $options
     * @return array{record: AttendanceRecord, activity: ?ActivityLog}
     */
    public function timeOutWithActivity(User $user, ?OjtTerm $term = null, array $options = []): array
    {
        $result = DB::transaction(function () use ($user, $term, $options): array {
            $this->lockUser($user);

            $record = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
                ->where('status', AttendanceRecord::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                throw new ConflictException('no_open_session', 'There is no active duty session to time out.');
            }

            if ($record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            $breaks = $record->breaks()->get();

            if ($breaks->contains(fn (AttendanceBreak $break) => $break->isOpen())) {
                throw new ConflictException('open_break', 'End your current break before timing out.');
            }

            $now = CarbonImmutable::now('UTC');
            $timeIn = CarbonImmutable::instance($record->time_in_at);

            if ($now->lessThan($timeIn)) {
                throw new ConflictException('invalid_clock', 'The server clock is earlier than the recorded time in.');
            }

            /** @var OjtPolicy $policy */
            $policy = $record->policy;
            $calculated = $this->calculator->calculate($policy, $timeIn, $now, $breaks);

            $before = $this->snapshot($record->load('breaks'));

            $updates = array_merge($calculated, [
                'time_out_at' => $now,
                'status' => AttendanceRecord::STATUS_COMPLETED,
            ]);

            if (array_key_exists('remarks', $options) && is_string($options['remarks']) && $options['remarks'] !== '') {
                $updates['remarks'] = $options['remarks'];
            }

            $record->fill($updates);
            $record->save();

            $record->load('breaks', 'policy');
            $this->audit->log($user, 'attendance.time_out', $record, $before, $this->snapshot($record));

            $activity = null;
            $activityTitle = isset($options['activity_title']) && is_string($options['activity_title'])
                ? trim($options['activity_title'])
                : '';

            if ($activityTitle !== '') {
                $activityDescription = isset($options['activity_description']) && is_string($options['activity_description'])
                    ? trim($options['activity_description'])
                    : null;

                $activity = ActivityLog::create([
                    'user_id' => $user->id,
                    'ojt_term_id' => $record->ojt_term_id,
                    'attendance_record_id' => $record->id,
                    'log_date' => $record->attendance_date->format('Y-m-d'),
                    'title' => $activityTitle,
                    'description' => $activityDescription !== '' ? $activityDescription : null,
                    'duration_minutes' => null,
                ]);

                $this->audit->log($user, 'activity.created', $activity, null, [
                    'log_date' => $activity->log_date->toDateString(),
                    'title' => $activity->title,
                    'description' => $activity->description,
                    'duration_minutes' => $activity->duration_minutes,
                    'attendance_record_id' => $activity->attendance_record_id,
                ]);
            }

            return ['record' => $record, 'activity' => $activity];
        });

        $this->progressCache->forget($user->id, $result['record']->ojt_term_id);

        return $result;
    }

    public function openSessionFor(User $user, ?OjtTerm $term = null): ?AttendanceRecord
    {
        return AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->where('status', AttendanceRecord::STATUS_OPEN)
            ->with(['breaks', 'policy'])
            ->first();
    }

    /**
     * Start a manual break on the given open session.
     */
    public function startBreak(User $user, AttendanceRecord $record): AttendanceBreak
    {
        [$break, $termId] = DB::transaction(function () use ($user, $record) {
            $this->lockUser($user);

            $record = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($record->id);

            if ($record->status !== AttendanceRecord::STATUS_OPEN) {
                throw new ConflictException('session_not_open', 'Only an active duty session can take a break.');
            }

            if ($record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            /** @var OjtPolicy $policy */
            $policy = $record->policy;

            if ($policy->break_policy !== 'manual') {
                throw new ConflictException(
                    'breaks_not_enabled',
                    'Manual break tracking is not enabled by the policy for this session.',
                );
            }

            $hasOpenBreak = $record->breaks()->whereNull('break_end_at')->exists();

            if ($hasOpenBreak) {
                throw new ConflictException('break_already_open', 'You already have a break in progress.');
            }

            $now = CarbonImmutable::now('UTC');
            $timeIn = CarbonImmutable::instance($record->time_in_at);

            if ($now->lessThan($timeIn)) {
                $now = $timeIn;
            }

            $break = $record->breaks()->create([
                'break_start_at' => $now,
            ]);

            $this->audit->log($user, 'attendance.break_started', $record, null, [
                'break_id' => $break->id,
                'break_start_at' => $break->break_start_at->toIso8601ZuluString(),
            ]);

            return [$break, $record->ojt_term_id];
        });

        $this->progressCache->forget($user->id, $termId);

        return $break;
    }

    /**
     * End an open manual break. Breaks cannot span the end of a duty session.
     */
    public function endBreak(User $user, AttendanceBreak $break): AttendanceBreak
    {
        [$break, $termId] = DB::transaction(function () use ($user, $break) {
            $this->lockUser($user);

            $break = AttendanceBreak::query()
                ->whereKey($break->id)
                ->lockForUpdate()
                ->firstOrFail();

            $record = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->whereKey($break->attendance_record_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($break->break_end_at !== null) {
                throw new ConflictException('break_already_ended', 'This break has already ended.');
            }

            if ($record->status !== AttendanceRecord::STATUS_OPEN) {
                throw new ConflictException('session_not_open', 'This duty session is no longer active.');
            }

            if ($record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            $now = CarbonImmutable::now('UTC');
            if ($now->lessThan($break->break_start_at)) {
                $now = CarbonImmutable::instance($break->break_start_at);
            }

            $break->update(['break_end_at' => $now]);
            $break->refresh();

            $this->audit->log($user, 'attendance.break_ended', $record, [
                'break_id' => $break->id,
                'break_end_at' => null,
            ], [
                'break_id' => $break->id,
                'break_end_at' => $break->break_end_at->toIso8601ZuluString(),
            ]);

            return [$break, $record->ojt_term_id];
        });

        $this->progressCache->forget($user->id, $termId);

        return $break;
    }

    private function lockUser(User $user): void
    {
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(AttendanceRecord $record): array
    {
        return [
            'status' => $record->status,
            'attendance_date' => $record->attendance_date?->format('Y-m-d'),
            'time_in_at' => $record->time_in_at?->toIso8601ZuluString(),
            'time_out_at' => $record->time_out_at?->toIso8601ZuluString(),
            'gross_minutes' => $record->gross_minutes,
            'break_minutes' => $record->break_minutes,
            'net_minutes' => $record->net_minutes,
            'rendered_minutes' => $record->rendered_minutes,
            'regular_minutes' => $record->regular_minutes,
            'overtime_minutes' => $record->overtime_minutes,
            'is_late' => (bool) $record->is_late,
            'is_self_corrected' => (bool) $record->is_self_corrected,
            'verification_status' => $record->verification_status,
            'ojt_policy_id' => $record->ojt_policy_id,
            'policy_version' => $record->relationLoaded('policy') ? $record->policy?->version : null,
        ];
    }
}
