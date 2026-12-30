<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CalendarOverride;
use App\Models\OjtPolicy;
use App\Models\OjtTerm;
use App\Models\User;
use App\Models\UserReview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Handles self-service full archive exports (JSON + CSV + avatar) and full account erasure.
 */
class AccountDataService
{
    public function __construct(
        private readonly ProgressCacheService $progressCache = new ProgressCacheService,
    ) {}

    /**
     * Build a temporary ZIP archive of all records belonging to the given user.
     *
     * @return array{path: string, filename: string, counts: array<string, int>}
     */
    public function createArchive(User $user): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is required for full archive downloads.');
        }

        $user->load('studentProfile');

        $terms = OjtTerm::query()->where('user_id', $user->id)->orderBy('id')->get();
        $policies = OjtPolicy::query()->where('user_id', $user->id)->orderBy('id')->get();
        $overrides = CalendarOverride::query()->where('user_id', $user->id)->orderBy('override_date')->get();
        $records = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->with('breaks')
            ->orderBy('attendance_date')
            ->orderBy('time_in_at')
            ->get();
        $activities = ActivityLog::query()->where('user_id', $user->id)->orderBy('log_date')->orderBy('id')->get();
        $corrections = AttendanceCorrection::query()->where('user_id', $user->id)->orderBy('id')->get();
        $auditLogs = AuditLog::query()->where('user_id', $user->id)->orderBy('id')->get();
        $review = UserReview::query()->where('user_id', $user->id)->first();

        $policyVersions = $policies->pluck('version', 'id');

        $tempBase = tempnam(sys_get_temp_dir(), 'ojt_export_');
        if ($tempBase === false) {
            throw new RuntimeException('Unable to allocate temporary file for archive export.');
        }

        $zipPath = $tempBase.'.zip';
        @unlink($tempBase);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to open temporary ZIP archive.');
        }

        $breakCount = 0;
        $recordRows = $records->map(function (AttendanceRecord $record) use (&$breakCount, $policyVersions): array {
            $breaks = $record->breaks->map(fn ($b) => [
                'id' => $b->id,
                'break_start_at' => $b->break_start_at?->toIso8601ZuluString(),
                'break_end_at' => $b->break_end_at?->toIso8601ZuluString(),
            ])->all();
            $breakCount += count($breaks);

            return [
                'id' => $record->id,
                'ojt_term_id' => $record->ojt_term_id,
                'ojt_policy_id' => $record->ojt_policy_id,
                'policy_version' => $policyVersions[$record->ojt_policy_id] ?? null,
                'attendance_date' => $record->attendance_date?->format('Y-m-d'),
                'time_in_at' => $record->time_in_at?->toIso8601ZuluString(),
                'time_out_at' => $record->time_out_at?->toIso8601ZuluString(),
                'status' => $record->status,
                'gross_minutes' => $record->gross_minutes,
                'break_minutes' => $record->break_minutes,
                'net_minutes' => $record->net_minutes,
                'rendered_minutes' => $record->rendered_minutes,
                'regular_minutes' => $record->regular_minutes,
                'overtime_minutes' => $record->overtime_minutes,
                'is_late' => (bool) $record->is_late,
                'is_self_corrected' => (bool) $record->is_self_corrected,
                'verification_status' => $record->verification_status,
                'remarks' => $record->remarks,
                'breaks' => $breaks,
                'created_at' => $record->created_at?->toIso8601ZuluString(),
                'updated_at' => $record->updated_at?->toIso8601ZuluString(),
            ];
        })->all();

        $hasAvatar = false;
        $avatarPath = $user->avatar_path;
        if (is_string($avatarPath) && str_starts_with($avatarPath, "avatars/{$user->id}/")) {
            try {
                $disk = Storage::disk($this->avatarDisk());
                if ($disk->exists($avatarPath)) {
                    $contents = $disk->get($avatarPath);
                    $ext = strtolower(pathinfo($avatarPath, PATHINFO_EXTENSION)) ?: 'jpg';
                    if (is_string($contents) && $contents !== '') {
                        $zip->addFromString("avatar.{$ext}", $contents);
                        $hasAvatar = true;
                    }
                }
            } catch (Throwable) {
                // Skip avatar binary if storage is temporarily unavailable; structured data still exports.
            }
        }

        $counts = [
            'terms' => $terms->count(),
            'policies' => $policies->count(),
            'calendar_overrides' => $overrides->count(),
            'attendance_records' => $records->count(),
            'breaks' => $breakCount,
            'corrections' => $corrections->count(),
            'activity_logs' => $activities->count(),
            'audit_logs' => $auditLogs->count(),
            'reviews' => $review ? 1 : 0,
            'has_avatar' => $hasAvatar ? 1 : 0,
        ];

        $zip->addFromString('manifest.json', $this->encodeJson([
            'format' => 'ojt-duty-hours-tracker-archive-v1',
            'exported_at' => now('UTC')->toIso8601ZuluString(),
            'user_id' => $user->id,
            'counts' => $counts,
        ]));

        $zip->addFromString('account.json', $this->encodeJson([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'email_verified_at' => $user->email_verified_at?->toIso8601ZuluString(),
            'has_password' => $user->hasPassword(),
            'google_connected' => $user->hasGoogleLinked(),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'two_factor_confirmed_at' => $user->two_factor_confirmed_at?->toIso8601ZuluString(),
            'open_session_reminder_enabled' => (bool) $user->open_session_reminder_enabled,
            'open_session_reminder_minutes' => (int) ($user->open_session_reminder_minutes ?? 30),
            'created_at' => $user->created_at?->toIso8601ZuluString(),
            'updated_at' => $user->updated_at?->toIso8601ZuluString(),
        ]));

        $zip->addFromString('student_profile.json', $this->encodeJson(
            $user->studentProfile ? [
                'student_no' => $user->studentProfile->student_no,
                'school' => $user->studentProfile->school,
                'course' => $user->studentProfile->course,
                'company' => $user->studentProfile->company,
                'supervisor_name' => $user->studentProfile->supervisor_name,
                'contact_number' => $user->studentProfile->contact_number,
                'updated_at' => $user->studentProfile->updated_at?->toIso8601ZuluString(),
            ] : null,
        ));

        $zip->addFromString('terms.json', $this->encodeJson($terms->map(fn (OjtTerm $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'code' => $t->code,
            'company' => $t->company,
            'supervisor_name' => $t->supervisor_name,
            'is_active' => (bool) $t->is_active,
            'archived_at' => $t->archived_at?->toIso8601ZuluString(),
            'created_at' => $t->created_at?->toIso8601ZuluString(),
        ])->all()));

        $zip->addFromString('policies.json', $this->encodeJson($policies->map(fn (OjtPolicy $p) => [
            'id' => $p->id,
            'ojt_term_id' => $p->ojt_term_id,
            'version' => $p->version,
            'required_minutes' => $p->required_minutes,
            'prior_rendered_minutes' => (int) ($p->prior_rendered_minutes ?? 0),
            'timezone' => $p->timezone,
            'start_date' => $p->start_date?->format('Y-m-d'),
            'workdays' => $p->workdays,
            'shift_start' => $p->shift_start,
            'shift_end' => $p->shift_end,
            'grace_minutes' => $p->grace_minutes,
            'break_policy' => $p->break_policy,
            'fixed_break_minutes' => $p->fixed_break_minutes,
            'breaks_deductible' => (bool) $p->breaks_deductible,
            'daily_regular_minutes' => $p->daily_regular_minutes,
            'overtime_enabled' => (bool) $p->overtime_enabled,
            'rounding_mode' => $p->rounding_mode,
            'rounding_increment_minutes' => $p->rounding_increment_minutes,
            'is_active' => (bool) $p->is_active,
            'created_at' => $p->created_at?->toIso8601ZuluString(),
        ])->all()));

        $zip->addFromString('calendar_overrides.json', $this->encodeJson($overrides->map(fn (CalendarOverride $o) => [
            'id' => $o->id,
            'ojt_term_id' => $o->ojt_term_id,
            'override_date' => $o->override_date?->format('Y-m-d'),
            'type' => $o->type,
            'label' => $o->label,
            'notes' => $o->notes,
        ])->all()));

        $zip->addFromString('attendance_records.json', $this->encodeJson($recordRows));
        $zip->addFromString('attendance_records.csv', $this->buildAttendanceCsv($recordRows));

        $activityRows = $activities->map(fn (ActivityLog $a) => [
            'id' => $a->id,
            'ojt_term_id' => $a->ojt_term_id,
            'log_date' => $a->log_date?->format('Y-m-d'),
            'title' => $a->title,
            'description' => $a->description,
            'duration_minutes' => $a->duration_minutes,
            'attendance_record_id' => $a->attendance_record_id,
            'created_at' => $a->created_at?->toIso8601ZuluString(),
        ])->all();
        $zip->addFromString('activity_logs.json', $this->encodeJson($activityRows));
        $zip->addFromString('activity_logs.csv', $this->buildActivitiesCsv($activityRows));

        $zip->addFromString('corrections.json', $this->encodeJson($corrections->map(fn (AttendanceCorrection $c) => [
            'id' => $c->id,
            'attendance_record_id' => $c->attendance_record_id,
            'reason' => $c->reason,
            'proposed_time_in_at' => $c->proposed_time_in_at?->toIso8601ZuluString(),
            'proposed_time_out_at' => $c->proposed_time_out_at?->toIso8601ZuluString(),
            'proposed_breaks' => $c->proposed_breaks,
            'original_snapshot' => $c->original_snapshot,
            'status' => $c->status,
            'review_notes' => $c->review_notes,
            'reviewed_at' => $c->reviewed_at?->toIso8601ZuluString(),
            'applied_at' => $c->applied_at?->toIso8601ZuluString(),
        ])->all()));

        $zip->addFromString('audit_logs.json', $this->encodeJson($auditLogs->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'action' => $log->action,
            'auditable_type' => $log->auditable_type,
            'auditable_id' => $log->auditable_id,
            'before' => $log->before,
            'after' => $log->after,
            'ip' => $log->ip,
            'created_at' => $log->created_at?->toIso8601ZuluString(),
        ])->all()));

        $zip->addFromString('review.json', $this->encodeJson(
            $review ? [
                'id' => $review->id,
                'rating' => (int) $review->rating,
                'headline' => $review->headline,
                'body' => $review->body,
                'display_name' => $review->display_name,
                'display_context' => $review->display_context,
                'show_avatar' => (bool) $review->show_avatar,
                'status' => $review->status,
                'moderated_at' => $review->moderated_at?->toIso8601ZuluString(),
                'created_at' => $review->created_at?->toIso8601ZuluString(),
                'updated_at' => $review->updated_at?->toIso8601ZuluString(),
            ] : null,
        ));

        $zip->close();

        return [
            'path' => $zipPath,
            'filename' => 'ojt-tracker-archive-'.now('UTC')->format('Y-m-d').'.zip',
            'counts' => $counts,
        ];
    }

    /**
     * Permanently erase the user and all owned data in foreign-key-safe order.
     */
    public function deleteAccount(User $user): void
    {
        $userId = $user->id;
        $userEmail = $user->email;
        $termIds = DB::table('ojt_terms')->where('user_id', $userId)->pluck('id')->all();
        $hadApprovedReview = DB::table('user_reviews')
            ->where('user_id', $userId)
            ->where('status', UserReview::STATUS_APPROVED)
            ->exists();

        DB::transaction(function () use ($userId, $userEmail): void {
            $recordIds = DB::table('attendance_records')
                ->where('user_id', $userId)
                ->pluck('id');

            if ($recordIds->isNotEmpty()) {
                DB::table('attendance_breaks')->whereIn('attendance_record_id', $recordIds)->delete();
                DB::table('attendance_corrections')->whereIn('attendance_record_id', $recordIds)->delete();
            }

            DB::table('attendance_corrections')->where('user_id', $userId)->delete();
            DB::table('attendance_corrections')->where('requested_by', $userId)->update(['requested_by' => null]);
            DB::table('attendance_corrections')->where('reviewed_by', $userId)->update(['reviewed_by' => null]);
            DB::table('activity_logs')->where('user_id', $userId)->delete();
            DB::table('attendance_records')->where('user_id', $userId)->delete();
            DB::table('dtr_verification_requests')->where('user_id', $userId)->delete();
            DB::table('calendar_overrides')->where('user_id', $userId)->delete();
            DB::table('ojt_policies')->where('user_id', $userId)->delete();
            DB::table('ojt_terms')->where('user_id', $userId)->delete();
            DB::table('student_profiles')->where('user_id', $userId)->delete();
            DB::table('user_reviews')->where('user_id', $userId)->delete();
            DB::table('audit_logs')
                ->where('user_id', $userId)
                ->orWhere('actor_id', $userId)
                ->delete();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('password_reset_tokens')) {
                DB::table('password_reset_tokens')->where('email', $userEmail)->delete();
            }

            DB::table('users')->where('id', $userId)->delete();
        });

        try {
            Storage::disk($this->avatarDisk())->deleteDirectory("avatars/{$userId}");
        } catch (Throwable) {
            // Non-fatal cleanup after DB commit.
        }

        $this->progressCache->forgetAllForUser($userId, $termIds);

        if ($hadApprovedReview) {
            app(UserReviewService::class)->forgetPublicCache();
        }
    }

    private function encodeJson(mixed $value): string
    {
        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildAttendanceCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'ID',
            'Term ID',
            'Policy Version',
            'Date',
            'Time In (UTC)',
            'Time Out (UTC)',
            'Status',
            'Gross (min)',
            'Break (min)',
            'Rendered (min)',
            'Regular (min)',
            'Overtime (min)',
            'Late',
            'Self-corrected',
            'Verification',
            'Remarks',
        ]);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['id'],
                $row['ojt_term_id'],
                $row['policy_version'],
                $row['attendance_date'],
                $row['time_in_at'],
                $row['time_out_at'],
                $row['status'],
                $row['gross_minutes'],
                $row['break_minutes'],
                $row['rendered_minutes'],
                $row['regular_minutes'],
                $row['overtime_minutes'],
                $row['is_late'] ? 'Yes' : 'No',
                $row['is_self_corrected'] ? 'Yes' : 'No',
                $row['verification_status'],
                $this->csvSafeText($row['remarks']),
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildActivitiesCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'ID',
            'Term ID',
            'Date',
            'Title',
            'Description',
            'Duration (min, informational)',
            'Linked Attendance ID',
            'Created At (UTC)',
        ]);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['id'],
                $row['ojt_term_id'],
                $row['log_date'],
                $this->csvSafeText($row['title']),
                $this->csvSafeText($row['description']),
                $row['duration_minutes'],
                $row['attendance_record_id'],
                $row['created_at'],
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function csvSafeText(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    private function avatarDisk(): string
    {
        return (string) config('filesystems.avatar_disk', 'local');
    }
}
