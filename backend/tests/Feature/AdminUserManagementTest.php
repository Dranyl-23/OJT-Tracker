<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\UserReview;
use App\Notifications\QueuedVerifyEmail;
use App\Services\OjtPolicyService;
use App\Services\UserReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(array $attributes = []): User
    {
        $admin = $this->makeUser(array_merge(['email' => 'admin@example.com'], $attributes));
        $admin->role = User::ROLE_ADMIN;
        $admin->save();

        return $admin;
    }

    public function test_guests_and_regular_students_cannot_access_admin_user_endpoints(): void
    {
        $target = $this->makeUser(['email' => 'target@example.com']);

        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->postJson("/api/admin/users/{$target->id}/verify-email")->assertUnauthorized();
        $this->postJson("/api/admin/users/{$target->id}/resend-verification")->assertUnauthorized();
        $this->postJson("/api/admin/users/{$target->id}/reset-two-factor")->assertUnauthorized();
        $this->postJson("/api/admin/users/{$target->id}/suspend")->assertUnauthorized();
        $this->postJson("/api/admin/users/{$target->id}/reactivate")->assertUnauthorized();
        $this->postJson("/api/admin/users/{$target->id}/role", ['role' => 'admin'])->assertUnauthorized();
        $this->deleteJson("/api/admin/users/{$target->id}")->assertUnauthorized();

        $student = $this->actingAsStudent(['email' => 'student@example.com']);
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->postJson("/api/admin/users/{$target->id}/verify-email")->assertForbidden();
        $this->postJson("/api/admin/users/{$target->id}/suspend")->assertForbidden();
        $this->postJson("/api/admin/users/{$target->id}/role", ['role' => 'admin'])->assertForbidden();
        $this->deleteJson("/api/admin/users/{$target->id}")->assertForbidden();

        // suspended_at is not mass-assignable via profile update.
        $this->putJson('/api/profile', [
            'name' => 'Student',
            'email' => 'student@example.com',
            'suspended_at' => now()->toIso8601String(),
        ])->assertOk();
        $this->assertNull($student->fresh()->suspended_at);
    }

    public function test_admin_users_directory_filters_and_aggregates_progress_without_leaking_private_logs(): void
    {
        $admin = $this->makeAdmin();

        $intern = $this->makeUser(['name' => 'Maria Intern', 'email' => 'maria@example.com']);
        $intern->google_id = 'google-sub-123';
        $intern->two_factor_secret = 'JBSWY3DPEHPK3PXP';
        $intern->two_factor_confirmed_at = now();
        $intern->save();

        $policy = app(OjtPolicyService::class)->activeFor($intern);
        AttendanceRecord::create([
            'user_id' => $intern->id,
            'ojt_term_id' => $policy->ojt_term_id,
            'ojt_policy_id' => $policy->id,
            'attendance_date' => '2026-01-05',
            'time_in_at' => now()->subHours(9),
            'time_out_at' => now()->subHour(),
            'status' => AttendanceRecord::STATUS_COMPLETED,
            'gross_minutes' => 480,
            'break_minutes' => 60,
            'net_minutes' => 420,
            'rendered_minutes' => 420,
            'regular_minutes' => 420,
            'overtime_minutes' => 0,
            'remarks' => 'SUPER_SECRET_ATTENDANCE_REMARK',
        ]);

        $unverified = $this->makeUser([
            'name' => 'Unverified Student',
            'email' => 'unverified@example.com',
            'email_verified_at' => null,
        ]);

        $suspended = $this->makeUser(['name' => 'Blocked Bot', 'email' => 'bot@example.com']);
        $suspended->suspended_at = now();
        $suspended->suspended_reason = 'Spam account';
        $suspended->save();

        $this->actingAs($admin, 'web');

        $all = $this->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.counts.total', 4)
            ->assertJsonPath('meta.counts.admins', 1)
            ->assertJsonPath('meta.counts.students', 3)
            ->assertJsonPath('meta.counts.suspended', 1)
            ->assertJsonPath('meta.counts.unverified', 1);

        $this->assertStringNotContainsString('SUPER_SECRET_ATTENDANCE_REMARK', (string) $all->getContent());
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', (string) $all->getContent());

        // Search Maria and verify active term progress + auth badges.
        $this->getJson('/api/admin/users?q=maria')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'maria@example.com')
            ->assertJsonPath('data.0.google_connected', true)
            ->assertJsonPath('data.0.two_factor_enabled', true)
            ->assertJsonPath('data.0.completed_sessions', 1)
            ->assertJsonPath('data.0.active_term.rendered_minutes', 420)
            ->assertJsonPath('data.0.active_term.required_minutes', 486 * 60);

        $this->getJson('/api/admin/users?role=admin')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_self', true);
        $this->getJson('/api/admin/users?status=suspended')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $suspended->id);
        $this->getJson('/api/admin/users?status=unverified')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $unverified->id);
    }

    public function test_admin_support_actions_verify_email_resend_link_and_reset_two_factor(): void
    {
        Notification::fake();
        $admin = $this->makeAdmin();

        $user = $this->makeUser([
            'email' => 'intern@school.edu.ph',
            'email_verified_at' => null,
        ]);
        $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
        $user->two_factor_recovery_codes = ['ABCD-EFGH'];
        $user->two_factor_confirmed_at = now();
        $user->save();

        $this->actingAs($admin, 'web');

        // Resend verification email.
        $this->postJson("/api/admin/users/{$user->id}/resend-verification")
            ->assertOk();
        Notification::assertSentTo($user, QueuedVerifyEmail::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_verification_resent', 'actor_id' => $admin->id]);

        // Manually verify email.
        $this->postJson("/api/admin/users/{$user->id}/verify-email")
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_email_verified', 'actor_id' => $admin->id]);

        // Resending after already verified returns 409.
        $this->postJson("/api/admin/users/{$user->id}/resend-verification")
            ->assertStatus(409)
            ->assertJsonPath('code', 'email_already_verified');

        // Reset 2FA.
        $this->postJson("/api/admin/users/{$user->id}/reset-two-factor")
            ->assertOk()
            ->assertJsonPath('data.two_factor_enabled', false);
        $fresh = $user->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_two_factor_reset', 'actor_id' => $admin->id]);

        // Resetting again returns 409.
        $this->postJson("/api/admin/users/{$user->id}/reset-two-factor")
            ->assertStatus(409)
            ->assertJsonPath('code', 'two_factor_not_enabled');
    }

    public function test_admin_suspend_invalidates_sessions_blocks_login_and_oauth_and_reactivate_restores(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser([
            'email' => 'student@example.com',
            'password' => 'secret123',
        ]);

        // Simulate existing DB session row for target.
        DB::table('sessions')->insert([
            'id' => 'active-target-session',
            'user_id' => $target->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $this->actingAs($admin, 'web');

        // Self-suspension is blocked.
        $this->postJson("/api/admin/users/{$admin->id}/suspend", ['reason' => 'Oops'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'cannot_suspend_self');

        // Suspend target.
        $this->postJson("/api/admin/users/{$target->id}/suspend", ['reason' => 'Repeated spam'])
            ->assertOk()
            ->assertJsonPath('data.is_suspended', true)
            ->assertJsonPath('data.suspended_reason', 'Repeated spam');

        $this->assertTrue($target->fresh()->isSuspended());
        $this->assertDatabaseMissing('sessions', ['id' => 'active-target-session']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_suspended', 'actor_id' => $admin->id]);

        // Suspended user with an existing authenticated session gets 403 account_suspended and is logged out.
        $this->actingAs($target->fresh(), 'web');
        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_suspended');
        $this->assertGuest('web');

        // Suspended user cannot sign in with password.
        $this->postJson('/api/login', [
            'email' => 'student@example.com',
            'password' => 'secret123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        // Suspended user cannot sign in with Google OAuth.
        config([
            'services.google.client_id' => 'test-id',
            'services.google.client_secret' => 'test-secret',
            'app.frontend_url' => 'https://dutytracker.example.com',
        ]);
        $googleMock = Mockery::mock(SocialiteUser::class);
        $googleMock->shouldReceive('getId')->andReturn('google-suspended-id');
        $googleMock->shouldReceive('getEmail')->andReturn('student@example.com');
        $googleMock->shouldReceive('getName')->andReturn('Student');
        $googleMock->shouldReceive('getNickname')->andReturn(null);
        $googleMock->user = ['email_verified' => true];
        Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
        Socialite::shouldReceive('user')->andReturn($googleMock);

        $this->get('/api/auth/google/callback')
            ->assertRedirectContains('https://dutytracker.example.com/login?oauth_error=')
            ->assertRedirectContains('suspended');
        $this->assertGuest('web');

        // Admin reactivates target -> login works again.
        $this->actingAs($admin, 'web');
        $this->postJson("/api/admin/users/{$target->id}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.is_suspended', false)
            ->assertJsonPath('data.suspended_reason', null);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_reactivated', 'actor_id' => $admin->id]);

        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', [
            'email' => 'student@example.com',
            'password' => 'secret123',
        ])->assertOk()->assertJsonPath('data.email', 'student@example.com');
    }

    public function test_admin_role_toggle_guards_self_and_delete_user_erases_data_and_flushes_review_cache(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeUser(['email' => 'other@example.com']);

        UserReview::forceCreate([
            'user_id' => $other->id,
            'rating' => 5,
            'body' => 'Approved review from a user that will later be deleted by admin.',
            'display_name' => 'Other U.',
            'status' => UserReview::STATUS_APPROVED,
            'moderated_at' => now(),
        ]);
        app(UserReviewService::class)->forgetPublicCache();
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($admin, 'web');

        // Self-demotion & self-deletion are blocked.
        $this->postJson("/api/admin/users/{$admin->id}/role", ['role' => 'student'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'cannot_demote_self');

        $this->deleteJson("/api/admin/users/{$admin->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'cannot_delete_self');

        // Promote then demote another user.
        $this->postJson("/api/admin/users/{$other->id}/role", ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.is_admin', true);
        $this->assertSame(User::ROLE_ADMIN, $other->fresh()->role);

        $this->postJson("/api/admin/users/{$other->id}/role", ['role' => 'student'])
            ->assertOk()
            ->assertJsonPath('data.role', 'student')
            ->assertJsonPath('data.is_admin', false);
        $this->assertSame(User::ROLE_STUDENT, $other->fresh()->role);

        // Delete target -> removes user & review, flushes public review cache, logs audit under admin.
        $this->deleteJson("/api/admin/users/{$other->id}")
            ->assertOk()
            ->assertJsonPath('meta.counts.total', 1);

        $this->assertDatabaseMissing('users', ['id' => $other->id]);
        $this->assertDatabaseCount('user_reviews', 0);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user_deleted', 'actor_id' => $admin->id]);
    }
}
