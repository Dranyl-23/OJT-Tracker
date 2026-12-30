<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\AttendanceRecord;
use App\Models\OjtTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OjtTermService
{
    public const DEFAULT_TERM_NAME = 'OJT Term 1';

    public const DEFAULT_TERM_CODE = 'TERM-1';

    public function __construct(
        private readonly ProgressCacheService $progressCache = new ProgressCacheService,
    ) {}

    /**
     * Return the user's currently active unarchived term, creating the first
     * default term lazily if the user has no terms at all.
     * Returns null when the user exists and has explicitly archived all terms.
     */
    public function activeFor(User $user): ?OjtTerm
    {
        $active = $user->terms()
            ->open()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if ($active) {
            return $active;
        }

        if ($user->terms()->doesntExist()) {
            return $this->createInitial($user);
        }

        return null;
    }

    /**
     * Resolve a term for read-only requests: honour explicit term_id query/header
     * (404 if not owned), otherwise fall back to active term or newest archived term.
     */
    public function resolveForRead(User $user, ?Request $request = null): ?OjtTerm
    {
        $requestedId = $this->requestedTermId($request);

        if ($requestedId !== null) {
            /** @var OjtTerm|null $term */
            $term = $user->terms()->whereKey($requestedId)->first();
            abort_if($term === null, 404, 'OJT term not found.');

            return $term;
        }

        $active = $this->activeFor($user);
        if ($active) {
            return $active;
        }

        return $user->terms()
            ->orderByDesc('archived_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Resolve a writable (unarchived) term for mutations; rejects archived terms
     * with a 409 ConflictException.
     */
    public function resolveForWrite(User $user, ?Request $request = null): OjtTerm
    {
        $requestedId = $this->requestedTermId($request);

        if ($requestedId !== null) {
            /** @var OjtTerm|null $term */
            $term = $user->terms()->whereKey($requestedId)->first();
            abort_if($term === null, 404, 'OJT term not found.');

            if ($term->isArchived()) {
                throw new ConflictException(
                    'term_archived',
                    'This OJT term is archived and read-only. Reopen it or switch to an active term first.',
                );
            }

            return $term;
        }

        $active = $this->activeFor($user);
        if (! $active) {
            throw new ConflictException(
                'no_active_term',
                'All your OJT terms are currently archived. Create a new term or reopen an archived one to record entries.',
            );
        }

        return $active;
    }

    public function ensureWritable(?OjtTerm $term): void
    {
        if (! $term) {
            throw new ConflictException(
                'no_active_term',
                'All your OJT terms are currently archived. Create a new term or reopen an archived one to record entries.',
            );
        }

        if ($term->isArchived()) {
            throw new ConflictException(
                'term_archived',
                'This OJT term is archived and read-only. Reopen it or switch to an active term first.',
            );
        }
    }

    public function createInitial(User $user): OjtTerm
    {
        $term = DB::transaction(function () use ($user): OjtTerm {
            User::whereKey($user->id)->lockForUpdate()->first();

            $existing = $user->terms()->orderByDesc('id')->first();
            if ($existing) {
                return $existing;
            }

            $profile = $user->studentProfile;

            return $user->terms()->create([
                'name' => self::DEFAULT_TERM_NAME,
                'code' => self::DEFAULT_TERM_CODE,
                'company' => $profile?->company,
                'supervisor_name' => $profile?->supervisor_name,
                'is_active' => true,
                'archived_at' => null,
            ]);
        });

        $this->progressCache->forget($user->id, $term->id);

        return $term;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createTerm(User $user, array $attributes, OjtPolicyService $policies, AuditLogService $audit): OjtTerm
    {
        $makeActive = (bool) ($attributes['make_active'] ?? true);

        $term = DB::transaction(function () use ($user, $attributes, $makeActive, $policies, $audit): OjtTerm {
            User::whereKey($user->id)->lockForUpdate()->first();

            if ($user->terms()->doesntExist()) {
                $this->createInitial($user);
            }

            $hasOpenSession = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->where('status', AttendanceRecord::STATUS_OPEN)
                ->exists();

            if ($makeActive && $hasOpenSession) {
                throw new ConflictException(
                    'term_has_open_session',
                    'Time out your current active duty session before switching to a new active term.',
                );
            }

            $previousActive = $user->terms()->open()->where('is_active', true)->first();

            if ($makeActive) {
                $user->terms()->update(['is_active' => false]);
            }

            $term = $user->terms()->create([
                'name' => $attributes['name'],
                'code' => $attributes['code'] ?? null,
                'company' => $attributes['company'] ?? null,
                'supervisor_name' => $attributes['supervisor_name'] ?? null,
                'is_active' => $makeActive,
                'archived_at' => null,
            ]);

            $policyAttributes = $policies->defaultAttributes();
            if ($previousActive) {
                $prevPolicy = $policies->activeFor($user, $previousActive);
                $policyAttributes = $policies->snapshot($prevPolicy);
                $policyAttributes['prior_rendered_minutes'] = 0;
                $policyAttributes['start_date'] = CarbonImmutable::now($prevPolicy->timezone ?: OjtPolicyService::DEFAULT_TIMEZONE)->toDateString();
                $policyAttributes['target_end_date'] = null;
            }
            if (! empty($attributes['required_minutes'])) {
                $policyAttributes['required_minutes'] = (int) $attributes['required_minutes'];
            }
            if (array_key_exists('prior_rendered_minutes', $attributes)) {
                $policyAttributes['prior_rendered_minutes'] = max(0, (int) $attributes['prior_rendered_minutes']);
            }
            if (! empty($attributes['start_date'])) {
                $policyAttributes['start_date'] = substr((string) $attributes['start_date'], 0, 10);
            }
            if (array_key_exists('target_end_date', $attributes)) {
                $policyAttributes['target_end_date'] = $attributes['target_end_date']
                    ? substr((string) $attributes['target_end_date'], 0, 10)
                    : null;
            }

            $policies->createInitial($user, $term, $policyAttributes);

            $audit->log($user, 'term.created', $term, null, [
                'name' => $term->name,
                'code' => $term->code,
                'is_active' => $term->is_active,
            ]);

            return $term->refresh();
        });

        $this->progressCache->forget($user->id, $term->id);

        return $term;
    }

    public function activate(User $user, OjtTerm $term, AuditLogService $audit): OjtTerm
    {
        $activated = DB::transaction(function () use ($user, $term, $audit): OjtTerm {
            User::whereKey($user->id)->lockForUpdate()->first();

            $term = $user->terms()->lockForUpdate()->findOrFail($term->id);

            if ($term->isArchived()) {
                throw new ConflictException(
                    'term_archived',
                    'Reopen this archived term before setting it as your active term.',
                );
            }

            $user->terms()->where('id', '!=', $term->id)->update(['is_active' => false]);
            $before = ['is_active' => (bool) $term->is_active];
            $term->is_active = true;
            $term->save();

            if (! $before['is_active']) {
                $audit->log($user, 'term.activated', $term, $before, [
                    'name' => $term->name,
                    'is_active' => true,
                ]);
            }

            return $term->refresh();
        });

        $this->progressCache->forget($user->id, $activated->id);

        return $activated;
    }

    public function archive(User $user, OjtTerm $term, AuditLogService $audit): OjtTerm
    {
        $archived = DB::transaction(function () use ($user, $term, $audit): OjtTerm {
            User::whereKey($user->id)->lockForUpdate()->first();

            $term = $user->terms()->lockForUpdate()->findOrFail($term->id);

            if ($term->isArchived()) {
                throw new ConflictException('term_already_archived', 'This OJT term is already archived.');
            }

            $hasOpenSession = AttendanceRecord::query()
                ->where('user_id', $user->id)
                ->where('ojt_term_id', $term->id)
                ->where('status', AttendanceRecord::STATUS_OPEN)
                ->exists();

            if ($hasOpenSession) {
                throw new ConflictException(
                    'term_has_open_session',
                    'Time out your open duty session in this term before archiving it.',
                );
            }

            $wasActive = (bool) $term->is_active;
            $term->is_active = false;
            $term->archived_at = CarbonImmutable::now('UTC');
            $term->save();

            if ($wasActive) {
                $replacement = $user->terms()
                    ->open()
                    ->where('id', '!=', $term->id)
                    ->orderByDesc('id')
                    ->first();

                if ($replacement) {
                    $replacement->update(['is_active' => true]);
                }
            }

            $audit->log($user, 'term.archived', $term, ['is_active' => $wasActive, 'archived_at' => null], [
                'name' => $term->name,
                'archived_at' => $term->archived_at?->toIso8601ZuluString(),
            ]);

            return $term->refresh();
        });

        $this->progressCache->forgetAllForUser($user->id, $user->terms()->pluck('id'));

        return $archived;
    }

    public function reopen(User $user, OjtTerm $term, AuditLogService $audit): OjtTerm
    {
        $reopened = DB::transaction(function () use ($user, $term, $audit): OjtTerm {
            User::whereKey($user->id)->lockForUpdate()->first();

            $term = $user->terms()->lockForUpdate()->findOrFail($term->id);

            if (! $term->isArchived()) {
                throw new ConflictException('term_not_archived', 'This OJT term is already active.');
            }

            $hasOtherActive = $user->terms()
                ->open()
                ->where('is_active', true)
                ->exists();

            $before = ['archived_at' => $term->archived_at?->toIso8601ZuluString()];
            $term->archived_at = null;
            $term->is_active = ! $hasOtherActive;
            $term->save();

            $audit->log($user, 'term.reopened', $term, $before, [
                'name' => $term->name,
                'is_active' => (bool) $term->is_active,
            ]);

            return $term->refresh();
        });

        $this->progressCache->forget($user->id, $reopened->id);

        return $reopened;
    }

    private function requestedTermId(?Request $request): ?int
    {
        if (! $request) {
            return null;
        }

        $raw = $request->query('term_id') ?? $request->header('X-OJT-Term');
        if ($raw === null || $raw === '') {
            return null;
        }

        if (! ctype_digit((string) $raw)) {
            abort(404, 'OJT term not found.');
        }

        $id = (int) $raw;
        abort_if($id <= 0, 404, 'OJT term not found.');

        return $id;
    }
}
