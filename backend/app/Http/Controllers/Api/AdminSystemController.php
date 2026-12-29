<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SystemHealthService;
use App\Services\TurnstileService;
use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AdminSystemController extends Controller
{
    public function __construct(
        private readonly SystemHealthService $health,
        private readonly TurnstileService $turnstile,
        private readonly AuditLogService $audit,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);
        $perPage = (int) ($validated['per_page'] ?? 20);

        $healthProbe = $this->health->probe();
        $hasFailedTable = Schema::hasTable('failed_jobs');
        $failedCount = $hasFailedTable ? (int) DB::table('failed_jobs')->count() : 0;

        $failedJobsData = [];
        $failedJobsMeta = [
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $perPage,
            'total' => 0,
        ];

        if ($hasFailedTable) {
            $paginator = DB::table('failed_jobs')
                ->orderByDesc('id')
                ->paginate($perPage);

            $failedJobsData = collect($paginator->items())
                ->map(fn (object $row): array => $this->formatFailedJob($row))
                ->values()
                ->all();

            $failedJobsMeta = [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ];
        }

        return response()->json([
            'data' => [
                'health' => [
                    'status' => $healthProbe['status'],
                    'database' => $healthProbe['database'],
                    'storage' => $healthProbe['storage'],
                    'redis' => $healthProbe['redis'],
                    'timestamp' => $healthProbe['timestamp'],
                ],
                'runtime' => [
                    'app_env' => (string) config('app.env'),
                    'app_debug' => (bool) config('app.debug'),
                    'app_timezone' => (string) config('app.timezone'),
                    'php_version' => PHP_VERSION,
                    'laravel_version' => Application::VERSION,
                    'database_connection' => (string) config('database.default'),
                    'session_driver' => (string) config('session.driver'),
                    'cache_store' => (string) config('cache.default'),
                    'queue_connection' => (string) config('queue.default'),
                    'avatar_disk' => (string) config('filesystems.avatar_disk', 'local'),
                    'mail_mailer' => (string) config('mail.default'),
                    'email_verification_required' => (bool) config('auth.require_email_verification', false),
                    'turnstile_enabled' => $this->turnstile->isEnabled(),
                    'google_oauth_enabled' => filled(config('services.google.client_id'))
                        && filled(config('services.google.client_secret')),
                    'review_moderation_email_configured' => trim((string) config('services.reviews.moderation_email', '')) !== '',
                ],
                'counts' => [
                    'open_sessions' => AttendanceRecord::query()
                        ->where('status', AttendanceRecord::STATUS_OPEN)
                        ->count(),
                    'pending_jobs' => $this->pendingJobsCount(),
                    'failed_jobs' => $failedCount,
                    'active_announcements' => Announcement::query()->activeNow()->count(),
                ],
                'failed_jobs' => [
                    'data' => $failedJobsData,
                    'meta' => $failedJobsMeta,
                ],
            ],
        ]);
    }

    public function retryJob(Request $request, string $uuid): JsonResponse
    {
        $row = $this->findFailedJob($uuid);
        if ($row === null) {
            return response()->json(['message' => 'Failed job not found.'], 404);
        }

        $jobName = $this->extractJobName((string) ($row->payload ?? ''));

        try {
            $exitCode = Artisan::call('queue:retry', ['id' => [$uuid]]);
            if ($exitCode !== 0) {
                return response()->json(['message' => 'Could not re-queue the failed job.'], 500);
            }
        } catch (Throwable) {
            return response()->json(['message' => 'Could not re-queue the failed job.'], 500);
        }

        /** @var User $actor */
        $actor = $request->user();
        $this->audit->log(
            $actor,
            'admin.failed_job_retried',
            null,
            ['uuid' => $uuid, 'queue' => $row->queue, 'job_name' => $jobName],
            ['retried' => true],
            $actor->id,
        );

        return response()->json([
            'message' => "Queued {$jobName} for retry.",
        ]);
    }

    public function retryAll(Request $request): JsonResponse
    {
        if (! Schema::hasTable('failed_jobs')) {
            return response()->json(['message' => 'There are no failed jobs to retry.']);
        }

        $count = (int) DB::table('failed_jobs')->count();
        if ($count === 0) {
            return response()->json(['message' => 'There are no failed jobs to retry.']);
        }

        try {
            $exitCode = Artisan::call('queue:retry', ['id' => ['all']]);
            if ($exitCode !== 0) {
                return response()->json(['message' => 'Could not retry failed jobs.'], 500);
            }
        } catch (Throwable) {
            return response()->json(['message' => 'Could not retry failed jobs.'], 500);
        }

        /** @var User $actor */
        $actor = $request->user();
        $this->audit->log(
            $actor,
            'admin.failed_jobs_retried_all',
            null,
            ['failed_jobs_count' => $count],
            ['retried_count' => $count],
            $actor->id,
        );

        return response()->json([
            'message' => "Queued {$count} failed ".($count === 1 ? 'job' : 'jobs').' for retry.',
        ]);
    }

    public function deleteJob(Request $request, string $uuid): JsonResponse
    {
        $row = $this->findFailedJob($uuid);
        if ($row === null) {
            return response()->json(['message' => 'Failed job not found.'], 404);
        }

        $jobName = $this->extractJobName((string) ($row->payload ?? ''));

        $deleted = false;
        try {
            $deleted = (bool) app('queue.failer')->forget($uuid);
        } catch (Throwable) {
            $deleted = false;
        }

        if (! $deleted) {
            DB::table('failed_jobs')->where('uuid', $uuid)->delete();
        }

        /** @var User $actor */
        $actor = $request->user();
        $this->audit->log(
            $actor,
            'admin.failed_job_deleted',
            null,
            ['uuid' => $uuid, 'queue' => $row->queue, 'job_name' => $jobName],
            null,
            $actor->id,
        );

        return response()->json([
            'message' => 'Failed job removed from the dead-letter table.',
        ]);
    }

    public function flushJobs(Request $request): JsonResponse
    {
        if (! Schema::hasTable('failed_jobs')) {
            return response()->json(['message' => 'Failed jobs table is already empty.']);
        }

        $count = (int) DB::table('failed_jobs')->count();
        if ($count === 0) {
            return response()->json(['message' => 'Failed jobs table is already empty.']);
        }

        Artisan::call('queue:flush');

        /** @var User $actor */
        $actor = $request->user();
        $this->audit->log(
            $actor,
            'admin.failed_jobs_flushed',
            null,
            ['failed_jobs_count' => $count],
            ['flushed' => true],
            $actor->id,
        );

        return response()->json([
            'message' => "Cleared {$count} failed ".($count === 1 ? 'job' : 'jobs').'.',
        ]);
    }

    private function findFailedJob(string $uuid): ?object
    {
        if (! Schema::hasTable('failed_jobs')) {
            return null;
        }

        return DB::table('failed_jobs')->where('uuid', $uuid)->first();
    }

    private function pendingJobsCount(): int
    {
        $connection = (string) config('queue.default', 'sync');

        if ($connection === 'database' && Schema::hasTable('jobs')) {
            return (int) DB::table('jobs')->count();
        }

        if ($connection === 'redis') {
            try {
                $redisConn = (string) config('queue.connections.redis.connection', 'default');
                $queueName = (string) config('queue.connections.redis.queue', 'default');

                return (int) Redis::connection($redisConn)->llen('queues:'.$queueName);
            } catch (Throwable) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatFailedJob(object $row): array
    {
        $exception = (string) ($row->exception ?? '');
        $firstLine = '';
        foreach (preg_split('/\r\n|\r|\n/', $exception) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $firstLine = $trimmed;
                break;
            }
        }

        $failedAt = null;
        if (! empty($row->failed_at)) {
            try {
                $failedAt = Carbon::parse((string) $row->failed_at)->toIso8601ZuluString();
            } catch (Throwable) {
                $failedAt = (string) $row->failed_at;
            }
        }

        return [
            'id' => (int) $row->id,
            'uuid' => (string) $row->uuid,
            'connection' => (string) $row->connection,
            'queue' => (string) $row->queue,
            'job_name' => $this->extractJobName((string) ($row->payload ?? '')),
            'exception_summary' => mb_substr($firstLine !== '' ? $firstLine : 'Job failed without an exception message.', 0, 240),
            'exception_excerpt' => mb_substr($exception, 0, 2000),
            'failed_at' => $failedAt,
        ];
    }

    private function extractJobName(string $rawPayload): string
    {
        try {
            $decoded = json_decode($rawPayload, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($decoded) && ! empty($decoded['displayName']) && is_string($decoded['displayName'])) {
                return $decoded['displayName'];
            }
            if (is_array($decoded) && ! empty($decoded['job']) && is_string($decoded['job'])) {
                return $decoded['job'];
            }
        } catch (Throwable) {
            // Fall through to generic label.
        }

        return 'Unknown queued job';
    }
}
