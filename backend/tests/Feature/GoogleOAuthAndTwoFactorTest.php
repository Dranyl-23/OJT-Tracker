<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Mockery;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class GoogleOAuthAndTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function mockGoogleSocialiteUser(
        string $id = 'google-sub-123',
        string $email = 'google.intern@example.com',
        string $name = 'Google Intern',
        bool $emailVerified = true,
    ): void {
        $socialiteUser = Mockery::mock(SocialiteUserContract::class);
        $socialiteUser->shouldReceive('getId')->andReturn($id);
        $socialiteUser->shouldReceive('getEmail')->andReturn($email);
        $socialiteUser->shouldReceive('getName')->andReturn($name);
        $socialiteUser->shouldReceive('getNickname')->andReturn(null);
        $socialiteUser->user = ['email_verified' => $emailVerified];

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }

    public function test_config_exposes_google_oauth_flag_without_leaking_client_secret(): void
    {
        config([
            'services.google.client_id' => 'google-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'super-secret-google-oauth-value',
        ]);

        $response = $this->getJson('/api/config')
            ->assertOk()
            ->assertJsonPath('data.oauth.google', true);

        $this->assertStringNotContainsString('super-secret-google-oauth-value', $response->getContent());
        $this->assertStringNotContainsString('google-client-id', $response->getContent());
    }

    public function test_google_oauth_onboards_new_passwordless_user_with_verified_email_and_initial_policy(): void
    {
        config([
            'app.frontend_url' => 'http://localhost:8080',
            'services.google.client_id' => 'client-id',
            'services.google.client_secret' => 'client-secret',
        ]);

        $this->mockGoogleSocialiteUser('google-9001', 'new.ojt@example.com', 'Maria Clara', true);

        $response = $this->get('/api/auth/google/callback');
        $response->assertRedirect('http://localhost:8080/dashboard');

        $this->assertAuthenticated();
        $user = User::query()->where('email', 'new.ojt@example.com')->firstOrFail();

        $this->assertSame('google-9001', $user->google_id);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(1, $user->terms()->count());
        $this->assertSame(1, $user->policies()->count());

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.google_connected', true)
            ->assertJsonPath('data.has_password', false)
            ->assertJsonPath('data.two_factor_enabled', false)
            ->assertJsonMissingPath('data.google_id');

        // Google-only users can set a local password without supplying a current password.
        $this->putJson('/api/profile/password', [
            'password' => 'MyNewPass123',
            'password_confirmation' => 'MyNewPass123',
        ])->assertOk()->assertJsonPath('data.has_password', true);

        $this->assertTrue(Hash::check('MyNewPass123', (string) $user->fresh()->password));
    }

    public function test_google_oauth_rejects_unverified_google_email_and_handles_existing_email_safely(): void
    {
        config([
            'app.frontend_url' => 'http://localhost:8080',
            'services.google.client_id' => 'client-id',
            'services.google.client_secret' => 'client-secret',
        ]);

        $existing = $this->makeUser(['email' => 'victim@example.com']);

        // Unverified Google email must never hijack or link to existing account.
        $this->mockGoogleSocialiteUser('attacker-sub', 'victim@example.com', 'Attacker', false);
        $res = $this->get('/api/auth/google/callback');
        $res->assertRedirect();
        $this->assertStringContainsString('/login?oauth_error=', (string) $res->headers->get('Location'));
        $this->assertGuest();
        $this->assertNull($existing->fresh()->google_id);

        // Verified Google email links cleanly and signs in existing user.
        $this->mockGoogleSocialiteUser('verified-sub', 'victim@example.com', 'Owner', true);
        $this->get('/api/auth/google/callback')->assertRedirect('http://localhost:8080/dashboard');
        $this->assertAuthenticatedAs($existing->fresh());
        $this->assertSame('verified-sub', $existing->fresh()->google_id);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $existing->id, 'action' => 'auth.google_linked']);
    }

    public function test_two_factor_enrollment_login_challenge_recovery_code_and_disable_flow(): void
    {
        $user = $this->actingAsStudent(['email' => '2fa@example.com', 'password' => 'secret123']);

        // Pending setup writes encrypted secret without activating 2FA yet.
        $setup = $this->postJson('/api/profile/two-factor/setup')
            ->assertOk()
            ->assertJsonStructure(['data' => ['secret', 'otpauth_uri', 'qr_data_uri']]);

        $secret = $setup->json('data.secret');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        // Wrong code must fail confirmation.
        $this->postJson('/api/profile/two-factor/confirm', ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $totp = new Google2FA;
        $validCode = $totp->getCurrentOtp($secret);

        $confirm = $this->postJson('/api/profile/two-factor/confirm', ['code' => $validCode])
            ->assertOk()
            ->assertJsonPath('data.two_factor_enabled', true);

        $recoveryCodes = $confirm->json('recovery_codes');
        $this->assertCount(8, $recoveryCodes);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'auth.two_factor_enabled']);

        // Secrets must never appear in /api/me or archive downloads.
        $me = $this->getJson('/api/me')->assertOk();
        $this->assertStringNotContainsString($secret, $me->getContent());

        // Logout and attempt sign-in: must pause on two_factor challenge without logging in.
        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest();

        $this->postJson('/api/login', ['email' => '2fa@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJson(['two_factor' => true]);
        $this->assertGuest();

        // Wrong code is rejected cleanly.
        $this->postJson('/api/two-factor-challenge', ['code' => '111111'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        // Single-use recovery code succeeds and is consumed immediately.
        $firstRecovery = $recoveryCodes[0];
        $this->postJson('/api/two-factor-challenge', ['recovery_code' => $firstRecovery])
            ->assertOk()
            ->assertJsonPath('data.email', '2fa@example.com');
        $this->assertAuthenticatedAs($user->fresh());

        // Replaying the same recovery code after another login fails cleanly.
        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', ['email' => '2fa@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJson(['two_factor' => true]);
        $this->postJson('/api/two-factor-challenge', ['recovery_code' => $firstRecovery])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recovery_code']);

        // Sign in with second unused recovery code, regenerate codes, then disable 2FA with password.
        $this->postJson('/api/two-factor-challenge', ['recovery_code' => $recoveryCodes[1]])->assertOk();

        $regen = $this->postJson('/api/profile/two-factor/recovery-codes', ['current_password' => 'secret123'])
            ->assertOk();
        $this->assertCount(8, $regen->json('recovery_codes'));
        $this->assertNotSame($recoveryCodes, $regen->json('recovery_codes'));

        $this->deleteJson('/api/profile/two-factor', ['current_password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->deleteJson('/api/profile/two-factor', ['current_password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('data.two_factor_enabled', false);

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'auth.two_factor_disabled']);
    }

    public function test_google_oauth_user_with_two_factor_is_routed_to_two_factor_challenge_before_login(): void
    {
        config([
            'app.frontend_url' => 'http://localhost:8080',
            'services.google.client_id' => 'client-id',
            'services.google.client_secret' => 'client-secret',
        ]);

        $user = $this->makeUser(['email' => 'oauth2fa@example.com']);
        $user->google_id = 'google-2fa-sub';
        $user->two_factor_secret = (new Google2FA)->generateSecretKey(32);
        $user->two_factor_recovery_codes = ['ABCD-EFGH'];
        $user->two_factor_confirmed_at = now();
        $user->save();

        $this->mockGoogleSocialiteUser('google-2fa-sub', 'oauth2fa@example.com', 'OAuth 2FA', true);

        $this->get('/api/auth/google/callback')->assertRedirect('http://localhost:8080/two-factor');
        $this->assertGuest();

        $this->postJson('/api/two-factor-challenge', ['recovery_code' => 'abcd-efgh'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('redirect', '/dashboard');

        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_google_oauth_handles_invalid_state_and_workspace_policy_errors_clearly(): void
    {
        config([
            'app.frontend_url' => 'http://localhost:8080',
            'services.google.client_id' => 'client-id',
            'services.google.client_secret' => 'client-secret',
        ]);

        // 1. Facebook Messenger in-app browser losing session state gets external-browser guidance.
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $inAppResponse = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; wv) AppleWebKit/537.36 [FB_IAB/ORC;FBAV/450.0.0.0]',
        ])->get('/api/auth/google/callback?state=abc&code=123');

        $inAppResponse->assertRedirect();
        $inAppLocation = urldecode((string) $inAppResponse->headers->get('Location'));
        $this->assertStringContainsString('/login?oauth_error=', $inAppLocation);
        $this->assertStringContainsString('Messenger', $inAppLocation);

        // 2. Google Workspace / G Suite admin policy restriction returns actionable message.
        $workspaceResponse = $this->get('/api/auth/google/callback?error=admin_policy_enforced');
        $workspaceResponse->assertRedirect();
        $workspaceLocation = urldecode((string) $workspaceResponse->headers->get('Location'));
        $this->assertStringContainsString('Google Workspace', $workspaceLocation);

        // 3. Linking failure while already signed in redirects back to /profile instead of /login.
        $user = $this->actingAsStudent();
        $linkCancelResponse = $this->withSession(['oauth.link_user_id' => $user->id])
            ->get('/api/auth/google/callback?error=access_denied');
        $linkCancelResponse->assertRedirect();
        $this->assertStringContainsString('/profile?oauth_error=', (string) $linkCancelResponse->headers->get('Location'));
    }

    public function test_google_only_user_can_delete_account_without_local_password(): void
    {
        $user = $this->makeUser(['email' => 'google.delete@example.com', 'password' => null]);
        $user->google_id = 'google-del-sub';
        $user->save();

        $this->actingAs($user, 'web');

        $this->deleteJson('/api/profile', ['confirmation' => 'DELETE'])->assertOk();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
