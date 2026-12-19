<?php

namespace Tests\Feature;

use App\Services\TurnstileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class SecurityAndMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_and_health_endpoints_report_runtime_flags_without_leaking_secrets(): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => '1x00000000000000000000AA',
            'services.turnstile.secret_key' => 'super-secret-turnstile-value',
            'services.monitoring.client_errors_enabled' => true,
        ]);

        $configResponse = $this->getJson('/api/config')->assertOk();
        $configResponse
            ->assertJsonPath('data.turnstile.enabled', true)
            ->assertJsonPath('data.turnstile.site_key', '1x00000000000000000000AA')
            ->assertJsonPath('data.client_error_reporting', true);

        $this->assertStringNotContainsString('super-secret-turnstile-value', $configResponse->getContent());

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonPath('storage', 'ok');
    }

    public function test_turnstile_gates_register_forgot_password_and_reset_password_when_enabled(): void
    {
        config([
            'app.frontend_url' => 'https://dutytracker.chainbudget.cc',
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => '1x00000000000000000000AA',
            'services.turnstile.secret_key' => 'secret-key-value',
            'services.turnstile.allowed_hostnames' => ['dutytracker.chainbudget.cc'],
        ]);

        // Missing token fails closed.
        $this->postJson('/api/register', [
            'name' => 'Bot Check',
            'email' => 'botcheck@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');

        // Wrong action or wrong hostname from Cloudflare fails closed.
        Http::fake([
            TurnstileService::SITEVERIFY_URL => Http::sequence()
                ->push(['success' => true, 'action' => 'wrong_action', 'hostname' => 'dutytracker.chainbudget.cc'], 200)
                ->push(['success' => true, 'action' => 'register', 'hostname' => 'evil.example.com'], 200)
                ->push(['success' => true, 'action' => 'register', 'hostname' => 'dutytracker.chainbudget.cc'], 200)
                ->push(['success' => false, 'error-codes' => ['invalid-input-response']], 200)
                ->push(['success' => true, 'action' => 'forgot_password', 'hostname' => 'dutytracker.chainbudget.cc'], 200)
                ->push(['success' => true, 'action' => 'reset_password', 'hostname' => 'dutytracker.chainbudget.cc'], 200),
        ]);

        $payload = [
            'name' => 'Real Intern',
            'email' => 'real-intern@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'turnstile_token' => 'tok-1',
        ];

        $this->postJson('/api/register', $payload)->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');
        $this->postJson('/api/register', $payload)->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');
        $this->postJson('/api/register', $payload)->assertCreated();

        $this->postJson('/api/forgot-password', [
            'email' => 'real-intern@example.com',
            'turnstile_token' => 'bad-tok',
        ])->assertUnprocessable()->assertJsonValidationErrors('turnstile_token');

        $this->postJson('/api/forgot-password', [
            'email' => 'real-intern@example.com',
            'turnstile_token' => 'good-forgot',
        ])->assertOk();

        $user = $this->makeUser(['email' => 'reset-turnstile@example.com']);
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'reset-turnstile@example.com',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
            'turnstile_token' => 'good-reset',
        ])->assertOk();
    }

    public function test_client_errors_dispatch_sentry_webhook_and_email_alerts_with_dedup(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        config([
            'queue.default' => 'sync',
            'services.monitoring.sentry_dsn' => 'https://publickey123@o123.ingest.sentry.io/456789',
            'services.monitoring.webhook_url' => 'https://hooks.example.com/alerts',
            'services.monitoring.alert_email' => 'alerts@example.com',
        ]);

        $this->postJson('/api/client-errors', [
            'message' => 'Uncaught TypeError: Cannot read properties of undefined',
            'source' => 'vue-error-handler',
            'route' => '/calendar',
            'component' => 'CalendarPage',
            'stack' => 'at CalendarPage.vue:14',
        ])->assertStatus(202);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/456789/envelope/'));
        Http::assertSent(fn ($request) => $request->url() === 'https://hooks.example.com/alerts'
            && ($request['route'] ?? null) === '/calendar');

        // Same error within cooldown window is deduplicated to prevent alert storms.
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        $this->postJson('/api/client-errors', [
            'message' => 'Uncaught TypeError: Cannot read properties of undefined',
            'source' => 'vue-error-handler',
            'route' => '/calendar',
        ])->assertStatus(202);

        Http::assertNothingSent();
    }
}
