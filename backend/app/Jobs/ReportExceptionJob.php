<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ReportExceptionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 15;

    /**
     * @param  array<string, mixed>  $event
     */
    public function __construct(public readonly array $event) {}

    public function handle(): void
    {
        $dsn = trim((string) config('services.monitoring.sentry_dsn', ''));
        if ($dsn !== '') {
            $this->sendToSentryEnvelope($dsn);
        }

        $alertEmail = trim((string) config('services.monitoring.alert_email', ''));
        if ($alertEmail !== '') {
            $this->sendEmailAlert($alertEmail);
        }

        $webhookUrl = trim((string) config('services.monitoring.webhook_url', ''));
        if ($webhookUrl !== '') {
            $this->sendWebhookAlert($webhookUrl);
        }
    }

    private function sendToSentryEnvelope(string $dsn): void
    {
        $parsed = parse_url($dsn);
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host']) || empty($parsed['user']) || empty($parsed['path'])) {
            Log::warning('Configured Sentry/GlitchTip DSN is malformed.');

            return;
        }

        $projectId = trim((string) $parsed['path'], '/');
        if ($projectId === '') {
            return;
        }

        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';
        $endpoint = "{$parsed['scheme']}://{$parsed['host']}{$port}/api/{$projectId}/envelope/";
        $eventId = str_replace('-', '', Str::uuid()->toString());
        $timestamp = now('UTC')->toIso8601ZuluString();

        $envelopeHeader = json_encode([
            'event_id' => $eventId,
            'sent_at' => $timestamp,
            'dsn' => $dsn,
        ], JSON_UNESCAPED_SLASHES);

        $itemHeader = json_encode(['type' => 'event'], JSON_UNESCAPED_SLASHES);

        $payload = json_encode([
            'event_id' => $eventId,
            'timestamp' => $timestamp,
            'platform' => $this->event['platform'] ?? 'php',
            'level' => $this->event['level'] ?? 'error',
            'environment' => $this->event['environment'] ?? 'production',
            'logger' => $this->event['source'] ?? 'ojt-tracker',
            'exception' => [
                'values' => [[
                    'type' => $this->event['type'] ?? 'Error',
                    'value' => $this->event['message'] ?? 'Unhandled application error',
                ]],
            ],
            'extra' => array_filter([
                'file' => $this->event['file'] ?? null,
                'line' => $this->event['line'] ?? null,
                'route' => $this->event['route'] ?? null,
                'method' => $this->event['method'] ?? null,
                'component' => $this->event['component'] ?? null,
                'user_id' => $this->event['user_id'] ?? null,
                'trace' => $this->event['trace'] ?? null,
            ], fn ($v) => $v !== null),
        ], JSON_UNESCAPED_SLASHES);

        try {
            Http::withHeaders([
                'Content-Type' => 'application/x-sentry-envelope',
                'X-Sentry-Auth' => "Sentry sentry_version=7, sentry_client=ojt-tracker/1.0, sentry_key={$parsed['user']}",
            ])
                ->timeout(8)
                ->withBody("{$envelopeHeader}\n{$itemHeader}\n{$payload}\n", 'application/x-sentry-envelope')
                ->post($endpoint);
        } catch (Throwable $exception) {
            Log::warning('Failed to forward error event to Sentry/GlitchTip endpoint.', [
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function sendEmailAlert(string $recipient): void
    {
        $appName = (string) config('app.name', 'OJT Duty Hours Tracker');
        $type = (string) ($this->event['type'] ?? 'Error');
        $message = (string) ($this->event['message'] ?? 'Unhandled application error');
        $env = (string) ($this->event['environment'] ?? 'production');

        $lines = [
            "{$appName} ({$env}) recorded an unhandled {$type}:",
            '',
            "Message: {$message}",
            'Platform: '.($this->event['platform'] ?? 'php'),
            'Route: '.($this->event['route'] ?? 'n/a'),
            'File/Line: '.($this->event['file'] ?? 'n/a').':'.($this->event['line'] ?? 'n/a'),
            'User ID: '.($this->event['user_id'] ?? 'guest'),
            'Timestamp (UTC): '.($this->event['occurred_at'] ?? now('UTC')->toIso8601ZuluString()),
        ];

        if (! empty($this->event['trace'])) {
            $lines[] = '';
            $lines[] = 'Stack excerpt:';
            $lines[] = (string) $this->event['trace'];
        }

        try {
            Mail::raw(implode("\n", $lines), function ($mail) use ($recipient, $appName, $type): void {
                $mail->to($recipient)->subject("[Alert] {$type} · {$appName}");
            });
        } catch (Throwable) {
            // Avoid secondary failures during alerting.
        }
    }

    private function sendWebhookAlert(string $url): void
    {
        try {
            Http::timeout(8)->post($url, [
                'app' => config('app.name', 'OJT Duty Hours Tracker'),
                'environment' => $this->event['environment'] ?? 'production',
                'platform' => $this->event['platform'] ?? 'php',
                'level' => $this->event['level'] ?? 'error',
                'type' => $this->event['type'] ?? 'Error',
                'message' => $this->event['message'] ?? 'Unhandled application error',
                'route' => $this->event['route'] ?? null,
                'file' => $this->event['file'] ?? null,
                'line' => $this->event['line'] ?? null,
                'occurred_at' => $this->event['occurred_at'] ?? now('UTC')->toIso8601ZuluString(),
            ]);
        } catch (Throwable) {
            // Avoid secondary failures during alerting.
        }
    }
}
