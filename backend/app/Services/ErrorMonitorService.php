<?php

namespace App\Services;

use App\Jobs\ReportExceptionJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ErrorMonitorService
{
    public function hasTargets(): bool
    {
        return trim((string) config('services.monitoring.sentry_dsn', '')) !== ''
            || trim((string) config('services.monitoring.alert_email', '')) !== ''
            || trim((string) config('services.monitoring.webhook_url', '')) !== '';
    }

    public function recordServerException(Throwable $exception, ?Request $request = null): void
    {
        if (! $this->hasTargets()) {
            return;
        }

        $fingerprint = sha1(implode('|', [
            'php',
            $exception::class,
            $exception->getFile(),
            $exception->getLine(),
        ]));

        if (! $this->acquireThrottle($fingerprint)) {
            return;
        }

        $trace = implode("\n", array_slice(
            explode("\n", $exception->getTraceAsString()),
            0,
            12,
        ));

        ReportExceptionJob::dispatch([
            'platform' => 'php',
            'level' => 'error',
            'environment' => (string) config('services.monitoring.environment', 'production'),
            'source' => 'laravel',
            'type' => $exception::class,
            'message' => mb_substr($exception->getMessage(), 0, 1000),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'route' => $request?->path(),
            'method' => $request?->method(),
            'user_id' => $request?->user()?->id,
            'trace' => mb_substr($trace, 0, 3000),
            'occurred_at' => now('UTC')->toIso8601ZuluString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordClientError(array $data, ?User $user, ?string $ip): void
    {
        if (! config('services.monitoring.client_errors_enabled', true)) {
            return;
        }

        Log::warning('Frontend runtime error reported.', [
            'user_id' => $user?->id,
            'ip' => $ip,
            'route' => $data['route'] ?? null,
            'component' => $data['component'] ?? null,
            'source' => $data['source'] ?? null,
            'message' => mb_substr((string) ($data['message'] ?? ''), 0, 500),
        ]);

        if (! $this->hasTargets()) {
            return;
        }

        $fingerprint = sha1(implode('|', [
            'js',
            (string) ($data['source'] ?? 'window'),
            (string) ($data['route'] ?? ''),
            mb_substr((string) ($data['message'] ?? ''), 0, 200),
        ]));

        if (! $this->acquireThrottle($fingerprint)) {
            return;
        }

        ReportExceptionJob::dispatch([
            'platform' => 'javascript',
            'level' => (string) ($data['level'] ?? 'error'),
            'environment' => (string) config('services.monitoring.environment', 'production'),
            'source' => (string) ($data['source'] ?? 'vue'),
            'type' => (string) ($data['component'] ?? 'FrontendError'),
            'message' => mb_substr((string) ($data['message'] ?? ''), 0, 1000),
            'route' => $data['route'] ?? null,
            'component' => $data['component'] ?? null,
            'user_id' => $user?->id,
            'trace' => isset($data['stack']) ? mb_substr((string) $data['stack'], 0, 3000) : null,
            'occurred_at' => now('UTC')->toIso8601ZuluString(),
        ]);
    }

    private function acquireThrottle(string $fingerprint): bool
    {
        try {
            return Cache::add("err_monitor:{$fingerprint}", true, now()->addMinutes(15));
        } catch (Throwable) {
            return true;
        }
    }
}
