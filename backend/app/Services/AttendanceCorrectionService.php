<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\AttendanceBreak;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\OjtPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrections never overwrite history silently: the original values are snapshotted
 * on request, and applying a correction records before/after values in the audit log.
 */
class AttendanceCorrectionService
{
    private readonly OjtTermService $terms;

    public function __construct(
        private readonly DutyHoursCalculatorService $calculator,
        private readonly AttendanceService $attendance,
        private readonly AuditLogService $audit,
        ?OjtTermService $terms = null,
        private readonly ProgressCacheService $progressCache = new ProgressCacheService,
    ) {
        $this->terms = $terms ?? new OjtTermService;
    }

    /**
     * @param  array<string, mixed>  $data  validated: time_in_at, time_out_at, reason, breaks?, review_notes?
     */
    public function requestCorrection(User $user, AttendanceRecord $record, array $data): AttendanceCorrection
    {
        return DB::transaction(function () use ($user, $record, $data) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $record = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($record->id);

            if ($record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            if ($record->status !== AttendanceRecord::STATUS_COMPLETED) {
                throw new ConflictException(
                    'correction_requires_completed',
                    'Only completed duty sessions can be corrected. Time out first.',
                );
            }

            $record->load('breaks', 'policy');
            /** @var OjtPolicy $policy */
            $policy = $record->policy;

            $timeIn = CarbonImmutable::parse($data['time_in_at'])->utc();
            $timeOut = CarbonImmutable::parse($data['time_out_at'])->utc();

            if (! $timeOut->greaterThan($timeIn)) {
                throw ValidationException::withMessages([
                    'time_out_at' => ['The corrected time out must be after the corrected time in.'],
                ]);
            }

            $proposedBreaks = null;
            if ($policy->break_policy === 'manual') {
                $pairs = $this->validatedBreaks($data['breaks'] ?? [], $timeIn, $timeOut);
                $proposedBreaks = array_map(fn (array $pair) => [
                    'start_at' => $pair[0]->toIso8601ZuluString(),
                    'end_at' => $pair[1]->toIso8601ZuluString(),
                ], $pairs);
            }

            $correction = AttendanceCorrection::create([
                'attendance_record_id' => $record->id,
                'user_id' => $user->id,
                'requested_by' => $user->id,
                'reason' => $data['reason'],
                'proposed_time_in_at' => $timeIn,
                'proposed_time_out_at' => $timeOut,
                'proposed_breaks' => $proposedBreaks,
                'original_snapshot' => $this->originalSnapshot($record),
                'status' => AttendanceCorrection::STATUS_PENDING,
            ]);

            $this->audit->log($user, 'correction.requested', $record, null, [
                'correction_id' => $correction->id,
                'reason' => $correction->reason,
                'proposed_time_in_at' => $timeIn->toIso8601ZuluString(),
                'proposed_time_out_at' => $timeOut->toIso8601ZuluString(),
                'original_snapshot' => $correction->original_snapshot,
            ]);

            return $correction->load('attendanceRecord');
        });
    }

    /**
     * Apply a pending correction. Until supervisor accounts exist, the owner self-approves;
     * the record is explicitly flagged as self-corrected and reset to unverified.
     */
    public function apply(User $user, AttendanceCorrection $correction, ?string $notes = null): AttendanceRecord
    {
        $record = DB::transaction(function () use ($user, $correction, $notes) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $correction = AttendanceCorrection::query()->lockForUpdate()->findOrFail($correction->id);
            $record = AttendanceRecord::query()->lockForUpdate()->findOrFail($correction->attendance_record_id);

            if ($correction->user_id !== $user->id || $record->user_id !== $user->id) {
                throw new ConflictException('correction_not_applicable', 'This correction does not belong to you.');
            }

            if ($record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            if ($correction->status !== AttendanceCorrection::STATUS_PENDING) {
                throw new ConflictException('correction_already_reviewed', 'This correction has already been reviewed.');
            }

            $record = $correction->attendanceRecord;
            if ($record && $record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            if ($record->status !== AttendanceRecord::STATUS_COMPLETED) {
                throw new ConflictException('correction_requires_completed', 'Only completed duty sessions can be corrected.');
            }

            $record->load('breaks', 'policy');
            /** @var OjtPolicy $policy */
            $policy = $record->policy;

            $timeIn = CarbonImmutable::instance($correction->proposed_time_in_at)->utc();
            $timeOut = CarbonImmutable::instance($correction->proposed_time_out_at)->utc();

            if (! $timeOut->greaterThan($timeIn)) {
                throw new ConflictException('invalid_correction', 'The proposed time out must be after the proposed time in.');
            }

            $breakPairs = [];
            if ($policy->break_policy === 'manual') {
                $stored = $correction->proposed_breaks ?? [];
                $breakPairs = array_map(fn (array $item) => [
                    CarbonImmutable::parse($item['start_at'])->utc(),
                    CarbonImmutable::parse($item['end_at'])->utc(),
                ], $stored);
                $breakPairs = $this->validatedBreaks(
                    array_map(fn (array $pair) => [
                        'start_at' => $pair[0]->toIso8601ZuluString(),
                        'end_at' => $pair[1]->toIso8601ZuluString(),
                    ], $breakPairs),
                    $timeIn,
                    $timeOut,
                );
            }

            $attendanceDate = $this->calculator->localDate($policy, $timeIn);
            $calculated = $this->calculator->calculate($policy, $timeIn, $timeOut, array_map(
                fn (array $pair) => ['start' => $pair[0], 'end' => $pair[1]],
                $breakPairs,
            ));
            $isLate = $this->calculator->isLate($policy, $timeIn, $attendanceDate);

            $before = $this->attendance->snapshot($record);
            $now = CarbonImmutable::now('UTC');

            $record->fill(array_merge($calculated, [
                'time_in_at' => $timeIn,
                'time_out_at' => $timeOut,
                'attendance_date' => $attendanceDate,
                'is_late' => $isLate,
                'is_self_corrected' => true,
                'verification_status' => 'unverified',
            ]));
            $record->verified_at = null;
            $record->dtr_verification_request_id = null;
            $record->save();

            if ($policy->break_policy === 'manual') {
                $record->breaks()->delete();
                foreach ($breakPairs as [$start, $end]) {
                    $record->breaks()->create([
                        'break_start_at' => $start,
                        'break_end_at' => $end,
                    ]);
                }
            }

            $correction->update([
                'status' => AttendanceCorrection::STATUS_APPLIED,
                'reviewed_by' => $user->id,
                'reviewed_at' => $now,
                'applied_at' => $now,
                'review_notes' => $notes,
            ]);

            $record->refresh()->load('breaks', 'policy');
            $this->audit->log($user, 'correction.applied', $record, $before, array_merge(
                $this->attendance->snapshot($record),
                [
                    'correction_id' => $correction->id,
                    'approval_type' => 'self_approved_without_supervisor',
                    'original_snapshot' => $correction->original_snapshot,
                ],
            ));

            return $record;
        });

        $this->progressCache->forget($user->id, $record->ojt_term_id);

        return $record;
    }

    public function reject(User $user, AttendanceCorrection $correction, ?string $notes = null): AttendanceCorrection
    {
        [$rejected, $termId] = DB::transaction(function () use ($user, $correction, $notes) {
            $correction = AttendanceCorrection::query()->lockForUpdate()->findOrFail($correction->id);

            if ($correction->user_id !== $user->id) {
                throw new ConflictException('correction_not_applicable', 'This correction does not belong to you.');
            }

            if ($correction->status !== AttendanceCorrection::STATUS_PENDING) {
                throw new ConflictException('correction_already_reviewed', 'This correction has already been reviewed.');
            }

            $record = $correction->attendanceRecord;
            if ($record && $record->ojt_term_id) {
                $this->terms->ensureWritable($record->term);
            }

            $correction->update([
                'status' => AttendanceCorrection::STATUS_REJECTED,
                'reviewed_by' => $user->id,
                'reviewed_at' => CarbonImmutable::now('UTC'),
                'review_notes' => $notes,
            ]);

            $this->audit->log(
                $user,
                'correction.rejected',
                $correction->attendanceRecord,
                ['status' => AttendanceCorrection::STATUS_PENDING],
                ['correction_id' => $correction->id, 'status' => AttendanceCorrection::STATUS_REJECTED, 'review_notes' => $notes],
            );

            return [$correction->refresh(), $record?->ojt_term_id];
        });

        $this->progressCache->forget($user->id, $termId);

        return $rejected;
    }

    /**
     * @param  array<int, array{start_at: string, end_at: string}>  $breaks
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function validatedBreaks(array $breaks, CarbonImmutable $timeIn, CarbonImmutable $timeOut): array
    {
        $pairs = [];

        foreach (array_values($breaks) as $index => $break) {
            $position = $index + 1;

            try {
                $start = CarbonImmutable::parse($break['start_at'] ?? '')->utc();
                $end = CarbonImmutable::parse($break['end_at'] ?? '')->utc();
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'breaks' => ["Break #{$position} has an invalid start or end time."],
                ]);
            }

            if (! $end->greaterThan($start)) {
                throw ValidationException::withMessages([
                    'breaks' => ["Break #{$position} must end after it starts."],
                ]);
            }

            if ($start->lessThan($timeIn) || $end->greaterThan($timeOut)) {
                throw ValidationException::withMessages([
                    'breaks' => ["Break #{$position} must fall inside the corrected duty interval."],
                ]);
            }

            $pairs[] = [$start, $end];
        }

        usort($pairs, fn (array $a, array $b) => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());

        for ($i = 1; $i < count($pairs); $i++) {
            if ($pairs[$i][0]->lessThan($pairs[$i - 1][1])) {
                throw ValidationException::withMessages([
                    'breaks' => ['Break intervals must not overlap.'],
                ]);
            }
        }

        return $pairs;
    }

    /**
     * @return array<string, mixed>
     */
    private function originalSnapshot(AttendanceRecord $record): array
    {
        return [
            'attendance_date' => $record->attendance_date?->format('Y-m-d'),
            'time_in_at' => $record->time_in_at?->toIso8601ZuluString(),
            'time_out_at' => $record->time_out_at?->toIso8601ZuluString(),
            'breaks' => $record->breaks->map(fn (AttendanceBreak $break) => [
                'id' => $break->id,
                'break_start_at' => $break->break_start_at->toIso8601ZuluString(),
                'break_end_at' => $break->break_end_at?->toIso8601ZuluString(),
            ])->all(),
            'gross_minutes' => $record->gross_minutes,
            'break_minutes' => $record->break_minutes,
            'net_minutes' => $record->net_minutes,
            'rendered_minutes' => $record->rendered_minutes,
            'regular_minutes' => $record->regular_minutes,
            'overtime_minutes' => $record->overtime_minutes,
            'is_late' => (bool) $record->is_late,
            'is_self_corrected' => (bool) $record->is_self_corrected,
            'policy_version' => $record->policy?->version,
            'captured_at' => CarbonImmutable::now('UTC')->toIso8601ZuluString(),
        ];
    }
}
