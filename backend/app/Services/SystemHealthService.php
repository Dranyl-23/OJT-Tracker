<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SystemHealthService
{
    /**
     * Run live infrastructure probes for database, avatar storage, and Redis (when configured).
     *
     * @return array{
     *     healthy: bool,
     *     status: string,
     *     database: string,
     *     storage: string,
     *     redis: string,
     *     timestamp: string
     * }
     */
    public function probe(): array
    {
        $dbStatus = 'ok';
        $storageStatus = 'ok';
        $redisStatus = 'skipped';

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $dbStatus = 'unavailable';
        }

        try {
            Storage::disk((string) config('filesystems.avatar_disk', 'local'))->exists('.health-probe');
        } catch (Throwable) {
            $storageStatus = 'unavailable';
        }

        $redisConnections = [];
        if ((string) config('session.driver') === 'redis') {
            $redisConnections[] = (string) (config('session.connection') ?: 'default');
        }
        if ((string) config('cache.default') === 'redis') {
            $redisConnections[] = (string) config('cache.stores.redis.connection', 'cache');
        }
        if ((string) config('queue.default') === 'redis') {
            $redisConnections[] = (string) config('queue.connections.redis.connection', 'default');
        }

        $redisConnections = array_values(array_unique(array_filter(
            $redisConnections,
            static fn (string $connection): bool => $connection !== '',
        )));

        if ($redisConnections !== []) {
            $redisStatus = 'ok';

            try {
                foreach ($redisConnections as $connection) {
                    Redis::connection($connection)->ping();
                }
            } catch (Throwable) {
                $redisStatus = 'unavailable';
            }
        }

        $healthy = $dbStatus === 'ok'
            && $storageStatus === 'ok'
            && $redisStatus !== 'unavailable';

        return [
            'healthy' => $healthy,
            'status' => $healthy ? 'ok' : 'error',
            'database' => $dbStatus,
            'storage' => $storageStatus,
            'redis' => $redisStatus,
            'timestamp' => now('UTC')->toIso8601ZuluString(),
        ];
    }
}
