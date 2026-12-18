<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrossOriginAuthTest extends TestCase
{
    use RefreshDatabase;

    private const FRONTEND_ORIGIN = 'http://localhost:5173';

    public function test_cors_preflight_allows_the_configured_frontend_origin_with_credentials(): void
    {
        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => self::FRONTEND_ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-xsrf-token',
        ]);

        $response->assertSuccessful()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND_ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Allow-Headers', 'content-type,x-xsrf-token');

        $this->assertStringContainsString('POST', (string) $response->headers->get('Access-Control-Allow-Methods'));
    }

    public function test_api_responses_include_credentialed_cors_headers_for_the_frontend_origin(): void
    {
        $this->withHeaders(['Origin' => self::FRONTEND_ORIGIN])
            ->getJson('/api/health')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND_ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_untrusted_origins_are_not_allowed_when_multiple_frontend_origins_are_configured(): void
    {
        // With a single allowed origin the cors library always advertises that one
        // origin (browsers still reject it for any other Origin). With multiple
        // origins it switches to per-request matching, which we verify here.
        config(['cors.allowed_origins' => [self::FRONTEND_ORIGIN, 'https://app.example.com']]);

        $allowed = $this->withHeaders(['Origin' => 'https://app.example.com'])
            ->getJson('/api/health')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $this->assertStringContainsString('Origin', (string) $allowed->headers->get('Vary'));

        $untrusted = $this->withHeaders(['Origin' => 'http://evil.example'])
            ->getJson('/api/health')
            ->assertOk();

        $untrusted->assertHeaderMissing('Access-Control-Allow-Origin');
        $untrusted->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_cors_preflight_from_an_untrusted_origin_is_not_allowed(): void
    {
        config(['cors.allowed_origins' => [self::FRONTEND_ORIGIN, 'https://app.example.com']]);

        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => 'http://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
        $response->assertHeaderMissing('Access-Control-Allow-Credentials');
        $this->assertNotSame('http://evil.example', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_cors_configuration_is_credentialed_and_scoped_to_api_paths(): void
    {
        $this->assertSame(['http://localhost:5173'], config('cors.allowed_origins'));
        $this->assertTrue(config('cors.supports_credentials'));
        $this->assertSame(['api/*'], config('cors.paths'));
    }

    public function test_csrf_cookie_endpoint_primes_the_readable_xsrf_token_cookie(): void
    {
        $response = $this->get('/api/csrf-cookie');

        $response->assertNoContent();
        $response->assertCookie('XSRF-TOKEN', null, false);
        $this->assertNotNull($response->getCookie('XSRF-TOKEN', false));
    }

    public function test_stateful_login_from_the_spa_origin_keeps_cors_headers_and_authenticates(): void
    {
        $user = $this->makeUser(['email' => 'student@example.com', 'password' => 'secret123']);

        // Prime the CSRF cookie the same way the SPA does before a guest auth request.
        $this->get('/api/csrf-cookie')->assertNoContent();
        $xsrf = $this->get('/api/csrf-cookie')->getCookie('XSRF-TOKEN', false)?->getValue();
        $this->assertNotNull($xsrf);

        $response = $this->withHeaders([
            'Origin' => self::FRONTEND_ORIGIN,
            'X-XSRF-TOKEN' => $xsrf,
        ])->postJson('/api/login', ['email' => 'student@example.com', 'password' => 'secret123']);

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND_ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $this->assertAuthenticatedAs($user, 'web');

        // The session cookie is HttpOnly and SameSite=Lax so it is sent with credentialed requests.
        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($sessionCookie);
        $this->assertTrue($sessionCookie->isHttpOnly());
        $this->assertSame('lax', $sessionCookie->getSameSite());
    }

    public function test_forwarded_client_ip_is_recorded_when_request_comes_from_a_trusted_proxy(): void
    {
        $user = $this->makeUser(['email' => 'proxy@example.com', 'password' => 'secret123']);

        $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ])->postJson('/api/login', ['email' => 'proxy@example.com', 'password' => 'secret123'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.login',
            'ip' => '203.0.113.9',
        ]);
    }

    public function test_forwarded_client_ip_is_ignored_from_an_untrusted_peer(): void
    {
        $user = $this->makeUser(['email' => 'direct@example.com', 'password' => 'secret123']);

        $this->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.10',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ])->postJson('/api/login', ['email' => 'direct@example.com', 'password' => 'secret123'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.login',
            'ip' => '198.51.100.10',
        ]);
        $this->assertDatabaseMissing('audit_logs', ['ip' => '203.0.113.9']);
    }
}
