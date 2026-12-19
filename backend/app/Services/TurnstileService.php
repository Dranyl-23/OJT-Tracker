<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileService
{
    public const SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function isEnabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false)
            && $this->siteKey() !== ''
            && $this->secretKey() !== '';
    }

    public function siteKey(): string
    {
        return trim((string) config('services.turnstile.site_key', ''));
    }

    public function secretKey(): string
    {
        return trim((string) config('services.turnstile.secret_key', ''));
    }

    /**
     * @return array<int, string>
     */
    public function allowedHostnames(): array
    {
        $configured = config('services.turnstile.allowed_hostnames', []);
        if (is_array($configured) && $configured !== []) {
            return array_values(array_unique(array_filter(array_map(
                fn ($h) => strtolower(trim((string) $h)),
                $configured,
            ))));
        }

        $frontendHost = parse_url((string) config('app.frontend_url', ''), PHP_URL_HOST);

        return is_string($frontendHost) && $frontendHost !== ''
            ? [strtolower(trim($frontendHost))]
            : [];
    }

    public function verify(?string $token, string $expectedAction, ?string $remoteIp = null): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        if (! is_string($token)) {
            return false;
        }

        $trimmed = trim($token);
        if ($trimmed === '' || strlen($trimmed) > 2048) {
            return false;
        }

        $secret = $this->secretKey();
        $allowedHostnames = $this->allowedHostnames();
        if ($secret === '' || $allowedHostnames === []) {
            return false;
        }

        $payload = [
            'secret' => $secret,
            'response' => $trimmed,
        ];
        if (is_string($remoteIp) && $remoteIp !== '') {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(8)
                ->post(self::SITEVERIFY_URL, $payload);

            if (! $response->successful()) {
                Log::warning('Turnstile siteverify returned non-success status.', [
                    'status' => $response->status(),
                ]);

                return false;
            }

            $body = $response->json();
            if (! is_array($body) || ($body['success'] ?? false) !== true) {
                return false;
            }

            $action = $body['action'] ?? null;
            if (! is_string($action) || $action !== $expectedAction) {
                return false;
            }

            $hostname = is_string($body['hostname'] ?? null)
                ? strtolower(trim($body['hostname']))
                : '';

            return $hostname !== '' && in_array($hostname, $allowedHostnames, true);
        } catch (Throwable $exception) {
            Log::warning('Turnstile siteverify request failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
