<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OjtPolicy;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_user_with_default_policy_and_audit_entry(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Juan Dela Cruz')
            ->assertJsonPath('data.email', 'juan@example.com')
            ->assertJsonPath('data.role', 'student')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertAuthenticated('web');

        $user = User::where('email', 'juan@example.com')->firstOrFail();
        $this->assertSame('student', $user->role);
        $this->assertTrue(Hash::check('secret123', $user->password));

        $policy = OjtPolicy::where('user_id', $user->id)->sole();
        $this->assertSame(1, $policy->version);
        $this->assertSame(486 * 60, $policy->required_minutes);
        $this->assertSame(now('Asia/Manila')->toDateString(), $policy->start_date->format('Y-m-d'));
        $this->assertNull($policy->target_end_date);
        $this->assertSame([1, 2, 3, 4, 5], $policy->workdays);
        $this->assertNull($policy->shift_start);
        $this->assertNull($policy->shift_end);
        $this->assertSame('Asia/Manila', $policy->timezone);
        $this->assertSame('fixed', $policy->break_policy);
        $this->assertSame(60, $policy->fixed_break_minutes);
        $this->assertTrue($policy->breaks_deductible);
        $this->assertSame(0, $policy->grace_minutes);
        $this->assertSame('none', $policy->rounding_mode);
        $this->assertSame(15, $policy->rounding_increment_minutes);
        $this->assertSame(480, $policy->daily_regular_minutes);
        $this->assertFalse($policy->overtime_enabled);

        $audit = AuditLog::where('action', 'auth.registered')->sole();
        $this->assertSame($user->id, $audit->actor_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame(['email' => 'juan@example.com'], $audit->after);

        // Status is 200 in real requests; in tests the session keeps the freshly created instance (201 quirk).
        $this->getJson('/api/me')
            ->assertSuccessful()
            ->assertJsonPath('data.email', 'juan@example.com');
    }

    public function test_registration_validation_rejects_missing_weak_mismatched_and_duplicate_data(): void
    {
        $this->postJson('/api/register', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->postJson('/api/register', [
            'name' => 'Weak Password',
            'email' => 'weak@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/register', [
            'name' => 'Mismatch',
            'email' => 'mismatch@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret124',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/register', [
            'name' => 'Invalid Email',
            'email' => 'not-an-email',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->makeUser(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Duplicate',
            'email' => 'taken@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'weak@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'mismatch@example.com']);
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest('web');
    }

    public function test_login_authenticates_with_valid_credentials_and_audits(): void
    {
        $user = $this->makeUser(['email' => 'student@example.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'student@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'student@example.com');

        $this->assertAuthenticatedAs($user, 'web');

        $audit = AuditLog::where('action', 'auth.login')->sole();
        $this->assertSame($user->id, $audit->actor_id);
        $this->assertSame($user->id, $audit->user_id);
    }

    public function test_login_fails_with_wrong_password_and_records_no_login_audit(): void
    {
        $user = $this->makeUser(['email' => 'student@example.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'student@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest('web');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'auth.login']);

        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'secret123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('audit_logs', ['action' => 'auth.login']);
        $this->assertSame($user->id, $user->fresh()->id);
    }

    public function test_logout_ends_the_session_and_audits(): void
    {
        $user = $this->makeUser(['email' => 'student@example.com', 'password' => 'secret123']);

        $this->postJson('/api/login', ['email' => 'student@example.com', 'password' => 'secret123'])->assertOk();

        $this->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out.');

        $this->assertGuest('web');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_id' => $user->id]);

        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_guest_cannot_access_protected_endpoints(): void
    {
        $endpoints = [
            ['getJson', '/api/me'],
            ['getJson', '/api/settings'],
            ['putJson', '/api/settings'],
            ['getJson', '/api/settings/history'],
            ['getJson', '/api/dashboard'],
            ['getJson', '/api/attendance'],
            ['getJson', '/api/attendance/active'],
            ['postJson', '/api/attendance/time-in'],
            ['postJson', '/api/attendance/time-out'],
            ['getJson', '/api/corrections'],
            ['getJson', '/api/activities'],
            ['postJson', '/api/activities'],
            ['getJson', '/api/calendar'],
            ['getJson', '/api/reports/summary?from=2026-01-01&to=2026-01-31'],
            ['getJson', '/api/reports/export?format=csv&from=2026-01-01&to=2026-01-31'],
            ['getJson', '/api/audit-logs'],
            ['putJson', '/api/profile'],
            ['putJson', '/api/profile/password'],
            ['putJson', '/api/profile/student'],
        ];

        foreach ($endpoints as [$method, $uri]) {
            $this->{$method}($uri, [])->assertUnauthorized();
        }

        $this->postJson('/api/logout')->assertUnauthorized();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_profile_update_changes_account_details_and_audits(): void
    {
        $user = $this->actingAsStudent(['name' => 'Old Name', 'email' => 'old@example.com']);

        $this->putJson('/api/profile', ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new@example.com');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name', 'email' => 'new@example.com']);

        $audit = AuditLog::where('action', 'profile.updated')->sole();
        $this->assertSame(['name' => 'Old Name', 'email' => 'old@example.com'], $audit->before);
        $this->assertSame(['name' => 'New Name', 'email' => 'new@example.com'], $audit->after);
    }

    public function test_profile_update_allows_own_email_but_rejects_another_users_email(): void
    {
        $this->actingAsStudent(['email' => 'mine@example.com']);
        $this->makeUser(['email' => 'other@example.com']);

        $this->putJson('/api/profile', ['name' => 'Mine', 'email' => 'mine@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email', 'mine@example.com');

        $this->putJson('/api/profile', ['name' => 'Mine', 'email' => 'other@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->putJson('/api/profile', ['name' => '', 'email' => 'bad-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_profile_update_without_changes_does_not_audit(): void
    {
        $user = $this->actingAsStudent(['name' => 'Same Name', 'email' => 'same@example.com']);

        $this->putJson('/api/profile', ['name' => 'Same Name', 'email' => 'same@example.com'])->assertOk();

        $this->assertSame(0, AuditLog::where('action', 'profile.updated')->count());
        $this->assertSame('Same Name', $user->fresh()->name);
    }

    public function test_password_change_requires_current_password_and_valid_new_password(): void
    {
        $user = $this->actingAsStudent(['password' => 'secret123']);

        $this->putJson('/api/profile/password', [
            'current_password' => 'wrong-password',
            'password' => 'newsecret456',
            'password_confirmation' => 'newsecret456',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/profile/password', [
            'current_password' => 'secret123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/profile/password', [
            'current_password' => 'secret123',
            'password' => 'newsecret456',
            'password_confirmation' => 'different456',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/profile/password', [
            'current_password' => 'secret123',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('secret123', $user->fresh()->password));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'auth.password_changed']);
    }

    public function test_password_change_updates_hash_and_audits(): void
    {
        $user = $this->actingAsStudent(['email' => 'student@example.com', 'password' => 'secret123']);

        $this->putJson('/api/profile/password', [
            'current_password' => 'secret123',
            'password' => 'newsecret456',
            'password_confirmation' => 'newsecret456',
        ])->assertOk()->assertJsonPath('message', 'Password updated.');

        $this->assertTrue(Hash::check('newsecret456', $user->fresh()->password));
        $this->assertFalse(Hash::check('secret123', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'actor_id' => $user->id]);

        // Log out and confirm only the new password can sign in again.
        $this->postJson('/api/logout')->assertOk();

        $this->postJson('/api/login', ['email' => 'student@example.com', 'password' => 'secret123'])
            ->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'student@example.com', 'password' => 'newsecret456'])
            ->assertOk();
    }

    public function test_student_profile_can_be_created_updated_and_read_back(): void
    {
        $user = $this->actingAsStudent();

        $payload = [
            'student_no' => '2021-00123',
            'school' => 'PUP',
            'course' => 'BSIT',
            'company' => 'Acme Software',
            'supervisor_name' => 'Jane Dela Cruz',
            'contact_number' => '09171234567',
        ];

        $this->putJson('/api/profile/student', $payload)
            ->assertOk()
            ->assertJsonPath('data.student_no', '2021-00123')
            ->assertJsonPath('data.school', 'PUP')
            ->assertJsonPath('data.company', 'Acme Software');

        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $user->id,
            'student_no' => '2021-00123',
            'supervisor_name' => 'Jane Dela Cruz',
        ]);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.student_profile.student_no', '2021-00123')
            ->assertJsonPath('data.student_profile.course', 'BSIT');

        $audit = AuditLog::where('action', 'profile.student_updated')->sole();
        $this->assertNull($audit->before);
        $this->assertSame('2021-00123', $audit->after['student_no']);
    }

    public function test_partial_student_profile_update_keeps_other_fields_and_allows_clearing(): void
    {
        $user = $this->actingAsStudent();

        $this->putJson('/api/profile/student', [
            'student_no' => '2021-00123',
            'school' => 'PUP',
        ])->assertOk();

        $this->putJson('/api/profile/student', [
            'school' => 'University of the Philippines',
        ])->assertOk()
            ->assertJsonPath('data.student_no', '2021-00123')
            ->assertJsonPath('data.school', 'University of the Philippines');

        $profile = StudentProfile::where('user_id', $user->id)->sole();
        $this->assertSame('2021-00123', $profile->student_no);

        $this->putJson('/api/profile/student', [
            'student_no' => null,
            'school' => null,
        ])->assertOk()
            ->assertJsonPath('data.student_no', null)
            ->assertJsonPath('data.school', null);
    }

    public function test_student_profile_validation_rejects_overlong_values(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/profile/student', [
            'student_no' => str_repeat('a', 61),
            'school' => str_repeat('b', 161),
            'course' => str_repeat('c', 161),
            'company' => str_repeat('d', 161),
            'supervisor_name' => str_repeat('e', 161),
            'contact_number' => str_repeat('f', 41),
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'student_no', 'school', 'course', 'company', 'supervisor_name', 'contact_number',
        ]);

        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_health_endpoint_reports_database_status(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonStructure(['status', 'database', 'timestamp']);
    }

    public function test_backend_no_longer_serves_the_spa_shell(): void
    {
        // The Vue SPA is a separate application in ../frontend; this app is API-only.
        $this->get('/')->assertNotFound();
        $this->get('/dashboard')->assertNotFound();
    }
}
