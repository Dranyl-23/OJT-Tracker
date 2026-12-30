<?php

namespace App\Services;

use App\Models\OjtPolicy;
use App\Models\OjtTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Manages immutable, per-user versioned OJT policies scoped by OJT term.
 * Saving settings never mutates an existing policy; it creates a new version.
 */
class OjtPolicyService
{
    public const DEFAULT_TIMEZONE = 'Asia/Manila';

    public const DEFAULT_REQUIRED_HOURS = 486;

    private readonly OjtTermService $terms;

    public function __construct(
        ?OjtTermService $terms = null,
        private readonly ProgressCacheService $progressCache = new ProgressCacheService,
    ) {
        $this->terms = $terms ?? new OjtTermService;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultAttributes(): array
    {
        return [
            'required_minutes' => self::DEFAULT_REQUIRED_HOURS * 60,
            'prior_rendered_minutes' => 0,
            'start_date' => CarbonImmutable::now(self::DEFAULT_TIMEZONE)->toDateString(),
            'target_end_date' => null,
            'workdays' => [1, 2, 3, 4, 5],
            'shift_start' => null,
            'shift_end' => null,
            'timezone' => self::DEFAULT_TIMEZONE,
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
            'grace_minutes' => 0,
            'rounding_mode' => 'none',
            'rounding_increment_minutes' => 15,
            'daily_regular_minutes' => 480,
            'overtime_enabled' => false,
        ];
    }

    public function activeFor(User $user, ?OjtTerm $term = null): OjtPolicy
    {
        $term ??= $this->terms->resolveForRead($user);

        if ($term) {
            $policy = $user->policies()
                ->where('ojt_term_id', $term->id)
                ->orderByDesc('version')
                ->first();

            if ($policy) {
                return $policy;
            }

            // Adopt any unlinked policies cleanly onto the initial term, otherwise create one.
            $unlinked = $user->policies()->whereNull('ojt_term_id')->orderByDesc('version')->get();
            if ($unlinked->isNotEmpty()) {
                $user->policies()->whereNull('ojt_term_id')->update(['ojt_term_id' => $term->id]);

                return $unlinked->first()->refresh();
            }

            return $this->createInitial($user, $term);
        }

        $policy = $user->policies()->orderByDesc('version')->first();

        return $policy ?? $this->createInitial($user);
    }

    /**
     * @param  array<string, mixed>|null  $attributes
     */
    public function createInitial(User $user, ?OjtTerm $term = null, ?array $attributes = null): OjtPolicy
    {
        $policy = DB::transaction(function () use ($user, $term, $attributes) {
            User::whereKey($user->id)->lockForUpdate()->first();

            $targetTerm = $term ?? $this->terms->activeFor($user) ?? $this->terms->createInitial($user);

            $existing = $user->policies()
                ->where('ojt_term_id', $targetTerm->id)
                ->orderByDesc('version')
                ->first();

            if ($existing) {
                return $existing;
            }

            $nextVersion = ((int) $user->policies()->max('version')) + 1;

            return $user->policies()->create(array_merge(
                $attributes ?? $this->defaultAttributes(),
                [
                    'ojt_term_id' => $targetTerm->id,
                    'version' => $nextVersion,
                ],
            ));
        });

        $this->progressCache->forget($user->id, $policy->ojt_term_id);

        return $policy;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{policy: OjtPolicy, created: bool}
     */
    public function saveVersion(User $user, array $attributes, ?OjtTerm $term = null): array
    {
        $result = DB::transaction(function () use ($user, $attributes, $term) {
            User::whereKey($user->id)->lockForUpdate()->first();

            $targetTerm = $term ?? $this->terms->resolveForWrite($user);
            $this->terms->ensureWritable($targetTerm);

            $active = $this->activeFor($user, $targetTerm);
            if (! array_key_exists('prior_rendered_minutes', $attributes)) {
                $attributes['prior_rendered_minutes'] = (int) ($active->prior_rendered_minutes ?? 0);
            }
            $normalized = $this->normalize($attributes);

            if ($this->snapshot($active) === $normalized) {
                return ['policy' => $active, 'created' => false];
            }

            $nextVersion = ((int) $user->policies()->max('version')) + 1;

            $policy = $user->policies()->create(array_merge($normalized, [
                'ojt_term_id' => $targetTerm->id,
                'version' => $nextVersion,
            ]));

            if (! $user->hasCompletedOnboarding()) {
                $user->forceFill(['onboarding_completed_at' => now()])->save();
            }

            return ['policy' => $policy->refresh(), 'created' => true];
        });

        if ($result['created']) {
            $this->progressCache->forget($user->id, $result['policy']->ojt_term_id);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function normalize(array $attributes): array
    {
        $workdays = array_values(array_unique(array_map('intval', $attributes['workdays'] ?? [])));
        sort($workdays);

        return [
            'required_minutes' => (int) $attributes['required_minutes'],
            'prior_rendered_minutes' => max(0, (int) ($attributes['prior_rendered_minutes'] ?? 0)),
            'start_date' => substr((string) $attributes['start_date'], 0, 10),
            'target_end_date' => ! empty($attributes['target_end_date']) ? substr((string) $attributes['target_end_date'], 0, 10) : null,
            'workdays' => $workdays,
            'shift_start' => ! empty($attributes['shift_start']) ? $this->normalizeTime($attributes['shift_start']) : null,
            'shift_end' => ! empty($attributes['shift_end']) ? $this->normalizeTime($attributes['shift_end']) : null,
            'timezone' => (string) $attributes['timezone'],
            'break_policy' => (string) $attributes['break_policy'],
            'fixed_break_minutes' => (int) ($attributes['fixed_break_minutes'] ?? 0),
            'breaks_deductible' => (bool) ($attributes['breaks_deductible'] ?? false),
            'grace_minutes' => (int) ($attributes['grace_minutes'] ?? 0),
            'rounding_mode' => (string) $attributes['rounding_mode'],
            'rounding_increment_minutes' => (int) ($attributes['rounding_increment_minutes'] ?? 15),
            'daily_regular_minutes' => (int) ($attributes['daily_regular_minutes'] ?? 480),
            'overtime_enabled' => (bool) ($attributes['overtime_enabled'] ?? false),
        ];
    }

    /**
     * Plain, normalized array representation of a persisted policy.
     *
     * @return array<string, mixed>
     */
    public function snapshot(OjtPolicy $policy): array
    {
        return $this->normalize([
            'required_minutes' => $policy->required_minutes,
            'prior_rendered_minutes' => (int) ($policy->prior_rendered_minutes ?? 0),
            'start_date' => $policy->start_date->format('Y-m-d'),
            'target_end_date' => $policy->target_end_date?->format('Y-m-d'),
            'workdays' => $policy->workdays ?? [],
            'shift_start' => $policy->shift_start,
            'shift_end' => $policy->shift_end,
            'timezone' => $policy->timezone,
            'break_policy' => $policy->break_policy,
            'fixed_break_minutes' => $policy->fixed_break_minutes,
            'breaks_deductible' => $policy->breaks_deductible,
            'grace_minutes' => $policy->grace_minutes,
            'rounding_mode' => $policy->rounding_mode,
            'rounding_increment_minutes' => $policy->rounding_increment_minutes,
            'daily_regular_minutes' => $policy->daily_regular_minutes,
            'overtime_enabled' => $policy->overtime_enabled,
        ]);
    }

    public function normalizeTime(string $time): string
    {
        if (strlen($time) === 5) {
            return $time.':00';
        }

        return substr($time, 0, 8);
    }
}
