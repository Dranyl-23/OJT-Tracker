<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Caches per-user/per-term completed attendance aggregates and calendar override maps.
 * Date-dependent completion estimates remain uncached so timezone/midnight rollovers stay live.
 */
class ProgressCacheService
{
    public const TTL_SECONDS = 21600;

    /**
     * @param  callable(): array<string, int>  $resolver
     * @return array<string, int>
     */
    public function rememberTotals(int $userId, ?int $termId, callable $resolver): array
    {
        return $this->remember($this->totalsKey($userId, $termId), $resolver);
    }

    /**
     * @param  callable(): array<string, string>  $resolver
     * @return array<string, string>
     */
    public function rememberOverrides(int $userId, ?int $termId, callable $resolver): array
    {
        return $this->remember($this->overridesKey($userId, $termId), $resolver);
    }

    public function forget(int $userId, ?int $termId = null): void
    {
        $keys = [
            $this->totalsKey($userId, null),
            $this->overridesKey($userId, null),
        ];

        if ($termId !== null) {
            $keys[] = $this->totalsKey($userId, $termId);
            $keys[] = $this->overridesKey($userId, $termId);
        }

        foreach (array_unique($keys) as $key) {
            try {
                Cache::forget($key);
            } catch (Throwable $exception) {
                Log::warning('Progress cache forget failed.', [
                    'key' => $key,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    /**
     * @param  iterable<int|string>  $termIds
     */
    public function forgetAllForUser(int $userId, iterable $termIds = []): void
    {
        $this->forget($userId, null);

        foreach ($termIds as $termId) {
            $this->forget($userId, (int) $termId);
        }
    }

    public function totalsKey(int $userId, ?int $termId): string
    {
        $scope = $termId !== null ? (string) $termId : 'all';

        return "ojt:progress:totals:u{$userId}:t{$scope}";
    }

    public function overridesKey(int $userId, ?int $termId): string
    {
        $scope = $termId !== null ? (string) $termId : 'all';

        return "ojt:progress:overrides:u{$userId}:t{$scope}";
    }

    /**
     * @template T of array
     *
     * @param  callable(): T  $resolver
     * @return T
     */
    private function remember(string $key, callable $resolver): array
    {
        try {
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable $exception) {
            Log::warning('Progress cache read failed; falling back to database.', [
                'key' => $key,
                'exception' => $exception::class,
            ]);

            return $resolver();
        }

        $value = $resolver();

        try {
            Cache::put($key, $value, self::TTL_SECONDS);
        } catch (Throwable $exception) {
            Log::warning('Progress cache write failed.', [
                'key' => $key,
                'exception' => $exception::class,
            ]);
        }

        return $value;
    }
}
