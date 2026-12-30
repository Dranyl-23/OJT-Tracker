<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\AttendanceRecord;
use App\Models\OjtPolicy;
use App\Models\OjtTerm;
use App\Models\User;
use App\Models\UserReview;
use App\Support\SqlLike;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminUserService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly AccountDataService $accountData,
    ) {}

    /**
     * @param  array{q?: string|null, role?: string|null, status?: string|null, per_page?: int|null}  $filters
     */
    public function paginateDirectory(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $role = $filters['role'] ?? 'all';
        $status = $filters['status'] ?? 'all';
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = User::query()
            ->withCount([
                'attendanceRecords as completed_sessions_count' => static function ($q): void {
                    $q->where('status', AttendanceRecord::STATUS_COMPLETED);
                },
            ])
            ->withMax('attendanceRecords as last_attendance_at', 'updated_at');

        if ($role === User::ROLE_ADMIN) {
            $allowlist = config('auth.admin_emails', []);
            $query->where(static function ($nested) use ($allowlist): void {
                $nested->where('role', User::ROLE_ADMIN);
                if (is_array($allowlist) && $allowlist !== []) {
                    $nested->orWhereIn(DB::raw('LOWER(email)'), $allowlist);
                }
            });
        } elseif ($role === User::ROLE_STUDENT) {
            $query->where('role', User::ROLE_STUDENT);
        }

        if ($status === 'suspended') {
            $query->whereNotNull('suspended_at');
        } elseif ($status === 'active') {
            $query->whereNull('suspended_at');
        } elseif ($status === 'unverified') {
            $query->whereNull('email_verified_at');
        }

        if ($search !== '') {
            $like = SqlLike::contains($search);
            $query->where(static function ($nested) use ($like): void {
                $nested
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $this->hydrateTermProgress($paginator->getCollection());

        return $paginator;
    }

    public function hydrateSingle(User $user): User
    {
        $user->loadCount([
            'attendanceRecords as completed_sessions_count' => static function ($q): void {
                $q->where('status', AttendanceRecord::STATUS_COMPLETED);
            },
        ]);
        $user->loadMax('attendanceRecords as last_attendance_at', 'updated_at');

        $this->hydrateTermProgress(collect([$user]));

        return $user;
    }

    /**
     * @return array{total: int, admins: int, students: int, suspended: int, unverified: int}
     */
    public function userCounts(): array
    {
        $total = User::query()->count();
        $allowlist = config('auth.admin_emails', []);
        $admins = User::query()
            ->where(static function ($nested) use ($allowlist): void {
                $nested->where('role', User::ROLE_ADMIN);
                if (is_array($allowlist) && $allowlist !== []) {
                    $nested->orWhereIn(DB::raw('LOWER(email)'), $allowlist);
                }
            })
            ->count();
        $suspended = User::query()->whereNotNull('suspended_at')->count();
        $unverified = User::query()->whereNull('email_verified_at')->count();

        return [
            'total' => $total,
            'admins' => $admins,
            'students' => max(0, $total - $admins),
            'suspended' => $suspended,
            'unverified' => $unverified,
        ];
    }

    public function verifyEmail(User $target, User $actor): User
    {
        if (! $target->hasVerifiedEmail()) {
            $target->email_verified_at = now();
            $target->save();

            $this->audit->log(
                $actor,
                'admin.user_email_verified',
                $target,
                ['email_verified' => false],
                ['email_verified' => true, 'target_email' => $target->email],
                $actor->id,
            );
        }

        return $this->hydrateSingle($target->fresh());
    }

    public function resendVerification(User $target, User $actor): User
    {
        if ($target->hasVerifiedEmail()) {
            throw new ConflictException('email_already_verified', 'This user email is already verified.');
        }

        $target->sendEmailVerificationNotification();

        $this->audit->log(
            $actor,
            'admin.user_verification_resent',
            $target,
            null,
            ['target_email' => $target->email],
            $actor->id,
        );

        return $this->hydrateSingle($target);
    }

    public function resetTwoFactor(User $target, User $actor): User
    {
        if (! $target->hasTwoFactorEnabled() && $target->two_factor_secret === null) {
            throw new ConflictException('two_factor_not_enabled', 'Two-factor authentication is not enabled for this user.');
        }

        $target->two_factor_secret = null;
        $target->two_factor_recovery_codes = null;
        $target->two_factor_confirmed_at = null;
        $target->save();

        $this->audit->log(
            $actor,
            'admin.user_two_factor_reset',
            $target,
            ['two_factor_enabled' => true],
            ['two_factor_enabled' => false, 'target_email' => $target->email],
            $actor->id,
        );

        return $this->hydrateSingle($target->fresh());
    }

    public function suspend(User $target, User $actor, ?string $reason = null): User
    {
        if ($target->id === $actor->id) {
            throw new ConflictException('cannot_suspend_self', 'You cannot suspend your own account.');
        }

        $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        $before = ['suspended_at' => $target->suspended_at?->toIso8601ZuluString(), 'suspended_reason' => $target->suspended_reason];

        $target->suspended_at = now();
        $target->suspended_reason = $cleanReason;
        $target->remember_token = Str::random(60);
        $target->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $target->id)->delete();
        }

        $this->audit->log(
            $actor,
            'admin.user_suspended',
            $target,
            $before,
            [
                'target_email' => $target->email,
                'suspended_at' => $target->suspended_at?->toIso8601ZuluString(),
                'suspended_reason' => $cleanReason,
            ],
            $actor->id,
        );

        if ($target->review()->where('status', UserReview::STATUS_APPROVED)->where('show_avatar', true)->exists()) {
            app(UserReviewService::class)->forgetPublicCache();
        }

        return $this->hydrateSingle($target->fresh());
    }

    public function reactivate(User $target, User $actor): User
    {
        if (! $target->isSuspended()) {
            return $this->hydrateSingle($target);
        }

        $before = [
            'suspended_at' => $target->suspended_at?->toIso8601ZuluString(),
            'suspended_reason' => $target->suspended_reason,
        ];

        $target->suspended_at = null;
        $target->suspended_reason = null;
        $target->save();

        $this->audit->log(
            $actor,
            'admin.user_reactivated',
            $target,
            $before,
            ['target_email' => $target->email, 'suspended_at' => null],
            $actor->id,
        );

        if ($target->review()->where('status', UserReview::STATUS_APPROVED)->where('show_avatar', true)->exists()) {
            app(UserReviewService::class)->forgetPublicCache();
        }

        return $this->hydrateSingle($target->fresh());
    }

    public function updateRole(User $target, string $newRole, User $actor): User
    {
        if ($target->id === $actor->id && $newRole !== User::ROLE_ADMIN) {
            throw new ConflictException('cannot_demote_self', 'You cannot revoke your own admin role.');
        }

        $previousRole = $target->role ?? User::ROLE_STUDENT;
        if ($previousRole !== $newRole) {
            $target->role = $newRole;
            $target->save();

            $this->audit->log(
                $actor,
                'admin.role_updated',
                $target,
                ['role' => $previousRole, 'target_email' => $target->email],
                ['role' => $newRole, 'target_email' => $target->email],
                $actor->id,
            );
        }

        return $this->hydrateSingle($target->fresh());
    }

    public function deleteUser(User $target, User $actor): void
    {
        if ($target->id === $actor->id) {
            throw new ConflictException('cannot_delete_self', 'You cannot delete your own account from the admin panel.');
        }

        $snapshot = [
            'id' => $target->id,
            'name' => $target->name,
            'email' => $target->email,
            'role' => $target->role,
        ];

        $this->accountData->deleteAccount($target);

        $this->audit->log(
            $actor,
            'admin.user_deleted',
            null,
            $snapshot,
            null,
            $actor->id,
        );
    }

    /**
     * Batch-hydrate each user's active term name, required minutes, and rendered minutes without N+1 queries.
     *
     * @param  Collection<int, User>  $users
     */
    private function hydrateTermProgress(Collection $users): void
    {
        if ($users->isEmpty()) {
            return;
        }

        $userIds = $users->pluck('id')->all();

        $termsByUser = OjtTerm::query()
            ->whereIn('user_id', $userIds)
            ->orderByDesc('is_active')
            ->orderByRaw('CASE WHEN archived_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('id')
            ->get()
            ->groupBy('user_id')
            ->map(static fn (Collection $group) => $group->first());

        $policiesByUser = OjtPolicy::query()
            ->whereIn('user_id', $userIds)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get()
            ->groupBy('user_id');

        $renderedRows = AttendanceRecord::query()
            ->whereIn('user_id', $userIds)
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->selectRaw('user_id, ojt_term_id, COALESCE(SUM(rendered_minutes), 0) as total_rendered')
            ->groupBy('user_id', 'ojt_term_id')
            ->get();

        $renderedMap = [];
        $renderedFallbackByUser = [];
        foreach ($renderedRows as $row) {
            $uid = (int) $row->user_id;
            $tid = $row->ojt_term_id !== null ? (int) $row->ojt_term_id : 0;
            $mins = (int) $row->total_rendered;
            $renderedMap["{$uid}:{$tid}"] = $mins;
            $renderedFallbackByUser[$uid] = ($renderedFallbackByUser[$uid] ?? 0) + $mins;
        }

        foreach ($users as $user) {
            /** @var OjtTerm|null $activeTerm */
            $activeTerm = $termsByUser->get($user->id);
            /** @var Collection<int, OjtPolicy> $userPolicies */
            $userPolicies = $policiesByUser->get($user->id, collect());

            $policy = $activeTerm
                ? ($userPolicies->firstWhere('ojt_term_id', $activeTerm->id) ?? $userPolicies->first())
                : $userPolicies->first();

            if (! $policy && ! $activeTerm) {
                $user->setAttribute('admin_term_progress', null);

                continue;
            }

            $required = (int) ($policy?->required_minutes ?? (OjtPolicyService::DEFAULT_REQUIRED_HOURS * 60));
            $prior = (int) ($policy?->prior_rendered_minutes ?? 0);
            $logged = $activeTerm
                ? (int) ($renderedMap["{$user->id}:{$activeTerm->id}"] ?? 0)
                : (int) ($renderedFallbackByUser[$user->id] ?? 0);
            $rendered = $logged + $prior;

            $percent = $required > 0 ? round(($rendered / $required) * 100, 1) : 0.0;

            $user->setAttribute('admin_term_progress', [
                'name' => $activeTerm?->name ?? 'Default term',
                'is_archived' => $activeTerm ? $activeTerm->archived_at !== null : false,
                'prior_rendered_minutes' => $prior,
                'logged_rendered_minutes' => $logged,
                'rendered_minutes' => $rendered,
                'required_minutes' => $required,
                'progress_percent' => $percent,
            ]);
        }
    }
}
