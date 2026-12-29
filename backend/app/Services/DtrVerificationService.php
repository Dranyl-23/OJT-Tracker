<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\AttendanceRecord;
use App\Models\DtrVerificationRequest;
use App\Models\OjtTerm;
use App\Models\User;
use App\Notifications\QueuedDtrVerificationCompleted;
use App\Notifications\QueuedSupervisorVerificationInvite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

class DtrVerificationService
{
    public const DEFAULT_EXPIRY_DAYS = 7;

    public function __construct(
        private readonly AttendanceReportService $reports,
        private readonly OjtPolicyService $policies,
        private readonly OjtTermService $terms,
        private readonly AuditLogService $audit,
        private readonly ProgressCacheService $progressCache = new ProgressCacheService,
    ) {}

    /**
     * List the owner's verification requests for the selected term, newest first, with live stale checks.
     *
     * @return Collection<int, DtrVerificationRequest>
     */
    public function listForUser(User $user, ?OjtTerm $term = null): Collection
    {
        $requests = DtrVerificationRequest::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $pendingIds = $requests
            ->filter(fn (DtrVerificationRequest $item): bool => $item->isPendingAndActive())
            ->flatMap(fn (DtrVerificationRequest $item): array => array_map('intval', $item->record_ids ?? []))
            ->unique()
            ->values()
            ->all();

        $recordsById = $pendingIds !== []
            ? AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->where('status', AttendanceRecord::STATUS_COMPLETED)
                ->whereIn('id', $pendingIds)
                ->get()
                ->keyBy('id')
            : collect();

        foreach ($requests as $item) {
            if (! $item->isPendingAndActive()) {
                $item->setAttribute('is_stale', false);

                continue;
            }

            $expectedIds = array_map('intval', $item->record_ids ?? []);
            $currentRecords = collect($expectedIds)
                ->map(fn (int $id) => $recordsById->get($id))
                ->filter()
                ->values();

            $stale = $currentRecords->count() !== count($expectedIds)
                || ! hash_equals($item->snapshot_hash, $this->snapshotHash($currentRecords));

            $item->setAttribute('is_stale', $stale);
        }

        return $requests;
    }

    /**
     * Create a new revocable, expiring verification link freezing all completed sessions in [from, to].
     *
     * @param  array{
     *     from: string,
     *     to: string,
     *     expires_in_days?: int|null,
     *     expected_supervisor_name?: string|null,
     *     expected_supervisor_email?: string|null,
     *     send_email?: bool|null
     * }  $data
     * @return array{request: DtrVerificationRequest, verification_url: string, email_dispatched: bool}
     */
    public function create(User $user, array $data, ?OjtTerm $term = null): array
    {
        if ($term !== null) {
            $this->terms->ensureWritable($term);
        }

        $from = (string) $data['from'];
        $to = (string) $data['to'];
        $expiresInDays = max(1, min(30, (int) ($data['expires_in_days'] ?? self::DEFAULT_EXPIRY_DAYS)));
        $supervisorName = isset($data['expected_supervisor_name']) && trim((string) $data['expected_supervisor_name']) !== ''
            ? trim((string) $data['expected_supervisor_name'])
            : null;
        $supervisorEmail = isset($data['expected_supervisor_email']) && trim((string) $data['expected_supervisor_email']) !== ''
            ? mb_strtolower(trim((string) $data['expected_supervisor_email']))
            : null;
        $sendEmail = (bool) ($data['send_email'] ?? false);

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $verification = DB::transaction(function () use (
            $user,
            $term,
            $from,
            $to,
            $expiresInDays,
            $supervisorName,
            $supervisorEmail,
            $tokenHash,
        ): DtrVerificationRequest {
            $records = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
                ->where('status', AttendanceRecord::STATUS_COMPLETED)
                ->whereBetween('attendance_date', [$from, $to])
                ->orderBy('id')
                ->get();

            if ($records->isEmpty()) {
                throw new ConflictException(
                    'no_completed_sessions_in_range',
                    'There are no completed duty sessions in this date range to verify.',
                );
            }

            $recordIds = $records->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $renderedMinutes = (int) $records->sum('rendered_minutes');
            $expiresAt = CarbonImmutable::now('UTC')->addDays($expiresInDays);

            $request = new DtrVerificationRequest;
            $request->user_id = $user->id;
            $request->ojt_term_id = $term?->id;
            $request->reference_code = $this->generateReferenceCode();
            $request->token_hash = $tokenHash;
            $request->from_date = $from;
            $request->to_date = $to;
            $request->expected_supervisor_name = $supervisorName;
            $request->expected_supervisor_email = $supervisorEmail;
            $request->record_ids = $recordIds;
            $request->snapshot_hash = $this->snapshotHash($records);
            $request->sessions_count = count($recordIds);
            $request->rendered_minutes = $renderedMinutes;
            $request->status = DtrVerificationRequest::STATUS_PENDING;
            $request->expires_at = $expiresAt;
            $request->save();

            $this->audit->log(
                $user,
                'verification.link_created',
                $request,
                null,
                [
                    'reference_code' => $request->reference_code,
                    'ojt_term_id' => $request->ojt_term_id,
                    'from_date' => $from,
                    'to_date' => $to,
                    'sessions_count' => $request->sessions_count,
                    'rendered_minutes' => $request->rendered_minutes,
                    'expires_at' => $expiresAt->toIso8601ZuluString(),
                    'expected_supervisor_name' => $supervisorName,
                ],
                $user->id,
            );

            return $request;
        });

        $verification->setAttribute('is_stale', false);
        $verificationUrl = $this->frontendUrl('/verify/'.$rawToken);
        $emailDispatched = false;

        if ($sendEmail && $supervisorEmail !== null) {
            $policy = $this->policies->activeFor($user, $term);
            $expiresLabel = $verification->expires_at
                ->setTimezone($policy->timezone ?: 'Asia/Manila')
                ->format('M j, Y g:i A T');

            try {
                Notification::route('mail', $supervisorEmail)->notify(new QueuedSupervisorVerificationInvite(
                    traineeName: $user->name,
                    supervisorName: $supervisorName,
                    referenceCode: $verification->reference_code,
                    fromDate: $from,
                    toDate: $to,
                    sessionsCount: (int) $verification->sessions_count,
                    renderedMinutes: (int) $verification->rendered_minutes,
                    verificationUrl: $verificationUrl,
                    expiresLabel: $expiresLabel,
                ));
                $emailDispatched = true;
            } catch (Throwable) {
                $emailDispatched = false;
            }
        }

        return [
            'request' => $verification,
            'verification_url' => $verificationUrl,
            'email_dispatched' => $emailDispatched,
        ];
    }

    public function revoke(User $user, DtrVerificationRequest $verification): DtrVerificationRequest
    {
        return DB::transaction(function () use ($user, $verification): DtrVerificationRequest {
            /** @var DtrVerificationRequest $locked */
            $locked = DtrVerificationRequest::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($verification->id);

            if ($locked->status !== DtrVerificationRequest::STATUS_PENDING) {
                throw new ConflictException(
                    'verification_already_finalized',
                    'This verification link has already been completed or revoked.',
                );
            }

            $locked->status = DtrVerificationRequest::STATUS_REVOKED;
            $locked->revoked_at = CarbonImmutable::now('UTC');
            $locked->save();

            $this->audit->log(
                $user,
                'verification.link_revoked',
                $locked,
                ['status' => DtrVerificationRequest::STATUS_PENDING],
                [
                    'status' => DtrVerificationRequest::STATUS_REVOKED,
                    'reference_code' => $locked->reference_code,
                ],
                $user->id,
            );

            $locked->setAttribute('is_stale', false);

            return $locked;
        });
    }

    /**
     * Resolve a raw public token into a supervisor-safe review packet (zero student email/PII).
     *
     * @return array<string, mixed>|null
     */
    public function inspectPublic(string $rawToken): ?array
    {
        $verification = $this->findByRawToken($rawToken);
        if ($verification === null) {
            return null;
        }

        return $this->buildPublicPayload($verification);
    }

    /**
     * Record a supervisor's Approve & Sign Off or Return for Revision decision.
     *
     * @param  array{
     *     decision: string,
     *     reviewer_name: string,
     *     reviewer_title: string,
     *     reviewer_email?: string|null,
     *     reviewer_remarks?: string|null
     * }  $data
     * @return array<string, mixed>|null
     */
    public function submitDecision(
        string $rawToken,
        array $data,
        ?string $ip = null,
        ?string $userAgent = null,
    ): ?array {
        $tokenHash = $this->hashRawToken($rawToken);
        if ($tokenHash === null) {
            return null;
        }

        $decision = (string) $data['decision'];
        $reviewerName = trim((string) $data['reviewer_name']);
        $reviewerTitle = trim((string) $data['reviewer_title']);
        $reviewerEmail = isset($data['reviewer_email']) && trim((string) $data['reviewer_email']) !== ''
            ? mb_strtolower(trim((string) $data['reviewer_email']))
            : null;
        $reviewerRemarks = isset($data['reviewer_remarks']) && trim((string) $data['reviewer_remarks']) !== ''
            ? trim((string) $data['reviewer_remarks'])
            : null;

        /** @var DtrVerificationRequest|null $finalized */
        $finalized = DB::transaction(function () use (
            $tokenHash,
            $decision,
            $reviewerName,
            $reviewerTitle,
            $reviewerEmail,
            $reviewerRemarks,
            $ip,
            $userAgent,
        ): ?DtrVerificationRequest {
            /** @var DtrVerificationRequest|null $verification */
            $verification = DtrVerificationRequest::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($verification === null) {
                return null;
            }

            if ($verification->status !== DtrVerificationRequest::STATUS_PENDING) {
                throw new ConflictException(
                    'verification_already_finalized',
                    'This verification link has already been completed or revoked.',
                );
            }

            if ($verification->isExpired()) {
                throw new ConflictException(
                    'verification_expired',
                    'This verification link has expired. Ask the intern to generate a fresh link.',
                );
            }

            $expectedIds = array_map('intval', $verification->record_ids ?? []);
            $records = AttendanceRecord::query()
                ->where('user_id', $verification->user_id)
                ->where('status', AttendanceRecord::STATUS_COMPLETED)
                ->whereIn('id', $expectedIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $records->count() !== count($expectedIds)
                || ! hash_equals($verification->snapshot_hash, $this->snapshotHash($records))
            ) {
                throw new ConflictException(
                    'verification_records_modified',
                    'One or more duty records in this period were modified after this link was created. Ask the intern to generate a new verification link.',
                );
            }

            $now = CarbonImmutable::now('UTC');
            $nextStatus = $decision === 'approve'
                ? DtrVerificationRequest::STATUS_APPROVED
                : DtrVerificationRequest::STATUS_REJECTED;

            $verification->status = $nextStatus;
            $verification->reviewed_at = $now;
            $verification->reviewer_name = $reviewerName;
            $verification->reviewer_title = $reviewerTitle;
            $verification->reviewer_email = $reviewerEmail;
            $verification->reviewer_remarks = $reviewerRemarks;
            $verification->reviewer_ip = $ip !== null ? mb_substr($ip, 0, 45) : null;
            $verification->reviewer_user_agent = $userAgent !== null ? mb_substr($userAgent, 0, 255) : null;
            $verification->save();

            if ($decision === 'approve') {
                AttendanceRecord::query()
                    ->where('user_id', $verification->user_id)
                    ->whereIn('id', $expectedIds)
                    ->update([
                        'verification_status' => 'verified',
                        'verified_at' => $now,
                        'dtr_verification_request_id' => $verification->id,
                    ]);
            }

            $this->audit->log(
                null,
                $decision === 'approve' ? 'verification.approved' : 'verification.rejected',
                $verification,
                ['status' => DtrVerificationRequest::STATUS_PENDING],
                [
                    'status' => $nextStatus,
                    'reference_code' => $verification->reference_code,
                    'from_date' => $verification->from_date?->format('Y-m-d'),
                    'to_date' => $verification->to_date?->format('Y-m-d'),
                    'sessions_count' => $verification->sessions_count,
                    'rendered_minutes' => $verification->rendered_minutes,
                    'reviewer_name' => $reviewerName,
                    'reviewer_title' => $reviewerTitle,
                    'reviewer_remarks' => $reviewerRemarks,
                    'record_ids' => $expectedIds,
                ],
                $verification->user_id,
            );

            return $verification;
        });

        if ($finalized === null) {
            return null;
        }

        $this->progressCache->forget($finalized->user_id, $finalized->ojt_term_id);

        $finalized->load(['user.studentProfile', 'term']);
        $this->dispatchCompletionNotifications($finalized, $decision, $rawToken);

        return $this->buildPublicPayload($finalized);
    }

    /**
     * Compute a deterministic SHA-256 snapshot digest across covered completed records.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    public function snapshotHash(Collection $records): string
    {
        $canonical = $records
            ->sortBy('id')
            ->values()
            ->map(static fn (AttendanceRecord $record): array => [
                'id' => (int) $record->id,
                'attendance_date' => $record->attendance_date?->format('Y-m-d'),
                'time_in_at' => $record->time_in_at?->toIso8601ZuluString(),
                'time_out_at' => $record->time_out_at?->toIso8601ZuluString(),
                'break_minutes' => (int) $record->break_minutes,
                'rendered_minutes' => (int) $record->rendered_minutes,
                'is_self_corrected' => (bool) $record->is_self_corrected,
            ])
            ->all();

        return hash('sha256', (string) json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    private function findByRawToken(string $rawToken): ?DtrVerificationRequest
    {
        $tokenHash = $this->hashRawToken($rawToken);
        if ($tokenHash === null) {
            return null;
        }

        return DtrVerificationRequest::query()
            ->with(['user.studentProfile', 'term'])
            ->where('token_hash', $tokenHash)
            ->first();
    }

    private function hashRawToken(string $rawToken): ?string
    {
        $trimmed = trim($rawToken);
        if (! preg_match('/^[a-f0-9]{32,128}$/i', $trimmed)) {
            return null;
        }

        return hash('sha256', strtolower($trimmed));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPublicPayload(DtrVerificationRequest $verification): array
    {
        $verification->loadMissing(['user.studentProfile', 'term']);
        /** @var User $trainee */
        $trainee = $verification->user;
        $profile = $trainee->studentProfile;

        $expectedIds = array_map('intval', $verification->record_ids ?? []);
        $records = AttendanceRecord::query()
            ->where('user_id', $trainee->id)
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->whereIn('id', $expectedIds)
            ->with(['breaks', 'policy', 'verificationRequest'])
            ->orderBy('attendance_date')
            ->orderBy('time_in_at')
            ->get();

        $isStale = $records->count() !== count($expectedIds)
            || ! hash_equals($verification->snapshot_hash, $this->snapshotHash($records));

        $packet = $this->reports->documentPacketForRecords(
            $trainee,
            $verification->from_date->format('Y-m-d'),
            $verification->to_date->format('Y-m-d'),
            $verification->term,
            $records,
        );

        $effectiveStatus = $verification->effectiveStatus();

        return [
            'reference_code' => $verification->reference_code,
            'status' => $verification->status,
            'effective_status' => $effectiveStatus,
            'is_stale' => $isStale,
            'expires_at' => $verification->expires_at?->toIso8601ZuluString(),
            'revoked_at' => $verification->revoked_at?->toIso8601ZuluString(),
            'created_at' => $verification->created_at?->toIso8601ZuluString(),
            'expected_supervisor_name' => $verification->expected_supervisor_name ?: $profile?->supervisor_name,
            'trainee' => [
                'name' => $trainee->name,
                'student_no' => $profile?->student_no,
                'school' => $profile?->school,
                'course' => $profile?->course,
                'company' => $profile?->company,
                'supervisor_name' => $profile?->supervisor_name,
            ],
            'packet' => [
                'term_name' => $packet['term_name'],
                'from' => $packet['from'],
                'to' => $packet['to'],
                'cutoff_label' => $packet['cutoff_label'],
                'timezone' => $packet['timezone'],
                'totals' => $packet['totals'],
                'dtr_days' => $packet['dtr_days'],
                'narrative_weeks' => $packet['narrative_weeks'],
                'narrative_totals' => $packet['narrative_totals'],
            ],
            'review' => $verification->reviewed_at !== null ? [
                'decision' => $verification->status,
                'reviewer_name' => $verification->reviewer_name,
                'reviewer_title' => $verification->reviewer_title,
                'reviewer_remarks' => $verification->reviewer_remarks,
                'reviewed_at' => $verification->reviewed_at->toIso8601ZuluString(),
            ] : null,
        ];
    }

    private function dispatchCompletionNotifications(
        DtrVerificationRequest $verification,
        string $decision,
        string $rawToken,
    ): void {
        $trainee = $verification->user;
        $from = $verification->from_date->format('Y-m-d');
        $to = $verification->to_date->format('Y-m-d');
        $reportsUrl = $this->frontendUrl('/reports');
        $receiptUrl = $this->frontendUrl('/verify/'.strtolower(trim($rawToken)));

        try {
            $trainee->notify(new QueuedDtrVerificationCompleted(
                recipientName: $trainee->name,
                traineeName: $trainee->name,
                decision: $decision,
                referenceCode: $verification->reference_code,
                fromDate: $from,
                toDate: $to,
                reviewerName: (string) $verification->reviewer_name,
                reviewerTitle: (string) $verification->reviewer_title,
                reviewerRemarks: $verification->reviewer_remarks,
                actionUrl: $reportsUrl,
                isSupervisorCopy: false,
            ));
        } catch (Throwable) {
            // Non-fatal if outbound mail is unavailable.
        }

        if (is_string($verification->reviewer_email) && filter_var($verification->reviewer_email, FILTER_VALIDATE_EMAIL)) {
            try {
                Notification::route('mail', $verification->reviewer_email)->notify(new QueuedDtrVerificationCompleted(
                    recipientName: (string) $verification->reviewer_name,
                    traineeName: $trainee->name,
                    decision: $decision,
                    referenceCode: $verification->reference_code,
                    fromDate: $from,
                    toDate: $to,
                    reviewerName: (string) $verification->reviewer_name,
                    reviewerTitle: (string) $verification->reviewer_title,
                    reviewerRemarks: $verification->reviewer_remarks,
                    actionUrl: $receiptUrl,
                    isSupervisorCopy: true,
                ));
            } catch (Throwable) {
                // Non-fatal if outbound mail is unavailable.
            }
        }
    }

    private function generateReferenceCode(): string
    {
        $year = CarbonImmutable::now('UTC')->format('Y');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = 'VER-'.$year.'-'.strtoupper(bin2hex(random_bytes(3)));
            if (! DtrVerificationRequest::query()->where('reference_code', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'VER-'.$year.'-'.strtoupper(bin2hex(random_bytes(5)));
    }

    private function frontendUrl(string $path): string
    {
        $base = rtrim((string) config('app.frontend_url', config('app.url', 'http://localhost:8080')), '/');

        return $base.(str_starts_with($path, '/') ? $path : '/'.$path);
    }
}
