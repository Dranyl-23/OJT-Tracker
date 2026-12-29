<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OjtPolicy;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_64 = 'iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAIAAAAlC+aJAAAAgElEQVR4nNXOMREAIBDAsNKRmRn/MhHxA9coyNrnUiZxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEufvwNQDkA0AvIhWp7UAAAAASUVORK5CYII=';

    private const TINY_JPEG_64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCABAAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDxGiiitjIKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooA//9k=';

    private const TINY_WEBP_64 = 'UklGRkQAAABXRUJQVlA4IDgAAACQAwCdASpAAEAAPm02mUmkIyKhIggAgA2JaQAAEDdYdgArxCmAAP76IZfOx7g/6D4aJ+S0AAAAAA==';

    private const TINY_PNG_16 = 'iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAI0lEQVR4nGNkZGJmIAUwkaSaYVQDcYCJSHVwMKqBGEByKAEARmIAJpbXrk4AAAAASUVORK5CYII=';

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
            ['postJson', '/api/email/verification-notification'],
            ['putJson', '/api/profile/password'],
            ['putJson', '/api/profile/student'],
            ['getJson', '/api/profile/avatar'],
            ['postJson', '/api/profile/avatar'],
            ['deleteJson', '/api/profile/avatar'],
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

    public function test_user_can_upload_view_replace_and_remove_profile_avatar(): void
    {
        Storage::fake('local');
        $user = $this->actingAsStudent();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null);

        $this->get('/api/profile/avatar')->assertNotFound();

        $pngFile = UploadedFile::fake()->createWithContent(
            '../../evil-name.png',
            (string) base64_decode(self::TINY_PNG_64),
        );

        $firstUpload = $this->postJson('/api/profile/avatar', ['avatar' => $pngFile])
            ->assertOk()
            ->assertJsonMissingPath('data.avatar_path');

        $firstUrl = (string) $firstUpload->json('data.avatar_url');
        $this->assertStringStartsWith('/api/profile/avatar?v=', $firstUrl);

        $user->refresh();
        $firstPath = $user->avatar_path;
        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith("avatars/{$user->id}/", $firstPath);
        $this->assertStringEndsWith('.png', $firstPath);
        $this->assertStringNotContainsString('evil-name', $firstPath);
        $this->assertTrue(Storage::disk('local')->exists($firstPath));

        $served = $this->get('/api/profile/avatar')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline');
        $this->assertStringContainsString('no-cache', (string) $served->headers->get('Cache-Control'));
        $this->assertStringContainsString("default-src 'none'", (string) $served->headers->get('Content-Security-Policy'));

        $versioned = $this->get($firstUrl)->assertOk();
        $this->assertStringContainsString('immutable', (string) $versioned->headers->get('Cache-Control'));

        $webpFile = UploadedFile::fake()->createWithContent(
            'portrait.webp',
            (string) base64_decode(self::TINY_WEBP_64),
        );

        $secondUpload = $this->postJson('/api/profile/avatar', ['avatar' => $webpFile])->assertOk();
        $secondUrl = (string) $secondUpload->json('data.avatar_url');
        $this->assertNotSame($firstUrl, $secondUrl);

        $user->refresh();
        $secondPath = $user->avatar_path;
        $this->assertNotNull($secondPath);
        $this->assertStringEndsWith('.webp', $secondPath);
        $this->assertFalse(Storage::disk('local')->exists($firstPath));
        $this->assertTrue(Storage::disk('local')->exists($secondPath));
        $this->get('/api/profile/avatar')->assertOk()->assertHeader('Content-Type', 'image/webp');

        $jpgFile = UploadedFile::fake()->createWithContent(
            'headshot.jpeg',
            (string) base64_decode(self::TINY_JPEG_64),
        );

        $this->postJson('/api/profile/avatar', ['avatar' => $jpgFile])->assertOk();
        $user->refresh();
        $thirdPath = $user->avatar_path;
        $this->assertNotNull($thirdPath);
        $this->assertStringEndsWith('.jpg', $thirdPath);
        $this->assertFalse(Storage::disk('local')->exists($secondPath));
        $this->assertTrue(Storage::disk('local')->exists($thirdPath));
        $this->get('/api/profile/avatar')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->deleteJson('/api/profile/avatar')
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null);

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertFalse(Storage::disk('local')->exists($thirdPath));
        $this->get('/api/profile/avatar')->assertNotFound();

        $this->deleteJson('/api/profile/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);

        $this->assertSame(3, AuditLog::where('action', 'profile.avatar_updated')->count());
        $removedAudit = AuditLog::where('action', 'profile.avatar_removed')->sole();
        $this->assertSame(['has_avatar' => true], $removedAudit->before);
        $this->assertSame(['has_avatar' => false], $removedAudit->after);
        $latestAvatarAudit = AuditLog::where('action', 'profile.avatar_updated')->latest('id')->first();
        $this->assertArrayNotHasKey('avatar_path', $latestAvatarAudit->after);
        $this->assertArrayHasKey('optimized', $latestAvatarAudit->after);
    }

    public function test_profile_avatar_rejects_svg_non_images_small_dimensions_and_oversized_files(): void
    {
        Storage::fake('local');
        $user = $this->actingAsStudent();

        $this->postJson('/api/profile/avatar', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $svgPayload = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('avatar.svg', $svgPayload),
        ])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('disguised.png', $svgPayload),
        ])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1; ?>'),
        ])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('tiny.png', (string) base64_decode(self::TINY_PNG_16)),
        ])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->postJson('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->create('huge.png', 5121, 'image/png'),
        ])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_profile_avatar_allows_valid_images_between_two_and_five_megabytes(): void
    {
        Storage::fake('local');
        $user = $this->actingAsStudent();

        // Build a valid ~3 MB JPEG by embedding valid COM (0xFF 0xFE) comment blocks before EOI.
        $baseJpeg = (string) base64_decode(self::TINY_JPEG_64);
        $commentBlock = "\xFF\xFE".pack('n', 60002).str_repeat('A', 60000);
        $largeJpeg = substr($baseJpeg, 0, -2).str_repeat($commentBlock, 55)."\xFF\xD9";
        $this->assertGreaterThan(3 * 1024 * 1024, strlen($largeJpeg));
        $this->assertLessThanOrEqual(5 * 1024 * 1024, strlen($largeJpeg));

        $file = UploadedFile::fake()->createWithContent('portrait-3mb.jpg', $largeJpeg);

        $this->postJson('/api/profile/avatar', ['avatar' => $file])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertNotNull($user->fresh()->avatar_path);
        $this->assertTrue(Storage::disk('local')->exists($user->fresh()->avatar_path));
    }

    public function test_profile_avatar_is_scoped_to_authenticated_user_and_not_mass_assignable(): void
    {
        Storage::fake('local');
        $owner = $this->actingAsStudent(['email' => 'owner@example.com']);

        $pngFile = UploadedFile::fake()->createWithContent(
            'avatar.png',
            (string) base64_decode(self::TINY_PNG_64),
        );
        $this->postJson('/api/profile/avatar', ['avatar' => $pngFile])->assertOk();

        $ownerPath = $owner->fresh()->avatar_path;
        $this->assertNotNull($ownerPath);

        $other = $this->makeUser(['email' => 'other-user@example.com']);
        $this->actingAs($other, 'web');

        $this->get('/api/profile/avatar')->assertNotFound();

        $this->putJson('/api/profile', [
            'name' => 'Other User',
            'email' => 'other-user@example.com',
            'avatar_path' => $ownerPath,
        ])->assertOk();

        $this->assertNull($other->fresh()->avatar_path);
    }

    public function test_forgot_and_reset_password_flow_uses_spa_url_and_invalidates_sessions(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://ojt.example.com']);

        $user = $this->makeUser([
            'email' => 'student@example.com',
            'password' => 'oldpass123',
        ]);

        // Ensure anti-enumeration on unknown email.
        $this->postJson('/api/forgot-password', ['email' => 'missing@example.com'])
            ->assertOk()
            ->assertJsonStructure(['message']);
        Notification::assertNothingSent();

        // Request reset for existing user (mixed case input normalizes to lowercase).
        $this->postJson('/api/forgot-password', ['email' => '  Student@Example.com  '])
            ->assertOk()
            ->assertJsonStructure(['message']);

        $capturedToken = null;
        Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $notification) use ($user, &$capturedToken): bool {
            $capturedToken = $notification->token;
            $mail = $notification->toMail($user);
            $this->assertStringStartsWith('https://ojt.example.com/reset-password?', $mail->actionUrl);
            $this->assertStringContainsString('email=student%40example.com', $mail->actionUrl);

            return true;
        });
        $this->assertNotNull($capturedToken);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset_requested', 'actor_id' => $user->id]);

        // Simulate an active database session to verify reset revokes existing sessions.
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert([
            'id' => 'old-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestBrowser',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        // Invalid token fails cleanly with 422.
        $this->postJson('/api/reset-password', [
            'token' => 'wrong-token',
            'email' => 'student@example.com',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        // Valid token resets password, revokes DB sessions, and logs audit event.
        $this->postJson('/api/reset-password', [
            'token' => $capturedToken,
            'email' => 'student@example.com',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertOk()->assertJsonPath('message', 'Your password has been reset. You can sign in now.');

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session-id']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset', 'actor_id' => $user->id]);

        // Old token cannot be reused.
        $this->postJson('/api/reset-password', [
            'token' => $capturedToken,
            'email' => 'student@example.com',
            'password' => 'another123',
            'password_confirmation' => 'another123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        // Can sign in with the new password.
        $this->postJson('/api/login', [
            'email' => 'student@example.com',
            'password' => 'newpass123',
        ])->assertOk();
    }

    public function test_email_verification_is_optional_by_default_and_enforced_when_enabled(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://ojt.example.com']);

        // Default: require_email_verification = false (instant access after signup).
        $this->assertFalse((bool) config('auth.require_email_verification'));
        $instantReg = $this->postJson('/api/register', [
            'name' => 'Instant Student',
            'email' => 'instant@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        $instantReg->assertJsonPath('data.verification_required', false);
        $this->getJson('/api/dashboard')->assertOk();
        Notification::assertNothingSent();

        // Log out before testing enforced mode.
        $this->postJson('/api/logout')->assertOk();

        // Enable email verification policy.
        config(['auth.require_email_verification' => true]);

        $verifiedReg = $this->postJson('/api/register', [
            'name' => 'Public Intern',
            'email' => 'intern@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated()
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.verification_required', true);

        $intern = User::findOrFail($verifiedReg->json('data.id'));

        $spaUrl = null;
        Notification::assertSentTo($intern, QueuedVerifyEmail::class, function (QueuedVerifyEmail $notification) use ($intern, &$spaUrl): bool {
            $spaUrl = $notification->toMail($intern)->actionUrl;
            $this->assertStringStartsWith('https://ojt.example.com/verify-email?', $spaUrl);

            return true;
        });
        $this->assertNotNull($spaUrl);

        // Unverified user is blocked from domain routes with machine-readable 403,
        // while /me, /logout, PUT /profile, and resend remain reachable.
        $this->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.email_verified', false);

        // Tampered hash or signature fails.
        $verificationQuery = parse_url((string) $spaUrl, PHP_URL_QUERY);
        parse_str(is_string($verificationQuery) ? $verificationQuery : '', $params);
        $this->getJson("/api/email/verify/{$params['id']}/wrong-hash?expires={$params['expires']}&signature={$params['signature']}")
            ->assertForbidden();
        $this->getJson("/api/email/verify/{$params['id']}/{$params['hash']}?expires={$params['expires']}&signature=bad")
            ->assertForbidden();

        // Valid signed link verifies cleanly (even from a separate unauthenticated context) without auto-login.
        $this->postJson('/api/logout')->assertOk();
        $this->getJson("/api/email/verify/{$params['id']}/{$params['hash']}?expires={$params['expires']}&signature={$params['signature']}")
            ->assertOk()
            ->assertJsonPath('verified', true);

        $this->assertGuest('web');
        $this->assertTrue($intern->fresh()->hasVerifiedEmail());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.email_verified', 'actor_id' => $intern->id]);

        // Sign back in -> domain routes now succeed.
        $this->actingAs($intern->fresh(), 'web');
        $this->getJson('/api/dashboard')->assertOk();

        // Changing email resets verification and sends a new verification link.
        Notification::fake();
        $this->putJson('/api/profile', [
            'name' => 'Public Intern',
            'email' => 'intern-new@example.com',
        ])->assertOk()
            ->assertJsonPath('data.email_verified', false);

        Notification::assertSentTo($intern->fresh(), QueuedVerifyEmail::class);
        $this->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');

        // Resending verification works while unverified.
        Notification::fake();
        $this->postJson('/api/email/verification-notification')->assertOk();
        Notification::assertSentTo($intern->fresh(), QueuedVerifyEmail::class);

        // Verify custom warm-editorial HTML + plain-text email templates render cleanly with inline brand mark.
        $verifyNotification = new QueuedVerifyEmail;
        $this->assertInstanceOf(ShouldQueue::class, $verifyNotification);
        $verifyHtml = (string) $verifyNotification->toMail($intern->fresh())->render();
        $this->assertStringContainsString('#f4f1ea', $verifyHtml);
        $this->assertStringContainsString('#161513', $verifyHtml);
        $this->assertStringContainsString('Verify your email.', $verifyHtml);
        $this->assertStringContainsString('Hi Public,', $verifyHtml);
        $this->assertStringContainsString('data:image/png;base64,', $verifyHtml);
        $this->assertStringNotContainsString('All rights reserved.', $verifyHtml);

        $resetNotification = new QueuedResetPassword('sample-reset-token');
        $this->assertInstanceOf(ShouldQueue::class, $resetNotification);
        $resetHtml = (string) $resetNotification->toMail($intern->fresh())->render();
        $this->assertStringContainsString('Reset your password.', $resetHtml);
        $this->assertStringContainsString('sample-reset-token', $resetHtml);
        $this->assertStringContainsString('data:image/png;base64,', $resetHtml);

        // Verify MailManager resolves SMTP schemes cleanly without requiring extra SDK packages.
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.scheme' => '',
        ]);
        $this->assertNotNull(app('mail.manager')->mailer('smtp')->getSymfonyTransport());
    }

    public function test_auth_notifications_queue_onto_database_driver_and_deliver_via_worker(): void
    {
        config([
            'queue.default' => 'database',
            'mail.default' => 'array',
            'auth.require_email_verification' => true,
            'app.frontend_url' => 'https://ojt.example.com',
        ]);

        $transport = app('mailer')->getSymfonyTransport();
        $transport->flush();

        $this->postJson('/api/register', [
            'name' => 'Queued Student',
            'email' => 'queued@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        $this->postJson('/api/forgot-password', [
            'email' => 'queued@example.com',
        ])->assertOk();

        // Both emails are queued asynchronously without blocking or sending synchronously.
        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertCount(0, $transport->messages());

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--once' => true,
        ])->assertSuccessful();

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--once' => true,
        ])->assertSuccessful();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertCount(2, $transport->messages());
    }

    public function test_onboarding_completion_endpoint_and_auto_completion_on_time_in_or_policy_update(): void
    {
        // 1. Fresh user starts with onboarding_completed = false and completes explicitly via endpoint.
        $userA = $this->actingAsStudent(['onboarding_completed_at' => null]);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.onboarding_completed', false);

        $this->postJson('/api/profile/onboarding/complete')
            ->assertOk()
            ->assertJsonPath('data.onboarding_completed', true);

        $this->assertNotNull($userA->fresh()->onboarding_completed_at);
        $this->assertSame(1, AuditLog::where('user_id', $userA->id)->where('action', 'profile.onboarding_completed')->count());

        // Calling a second time is idempotent and does not duplicate audit rows.
        $this->postJson('/api/profile/onboarding/complete')
            ->assertOk()
            ->assertJsonPath('data.onboarding_completed', true);
        $this->assertSame(1, AuditLog::where('user_id', $userA->id)->where('action', 'profile.onboarding_completed')->count());

        // 2. First Time In auto-completes onboarding.
        $userB = $this->actingAsStudent(['onboarding_completed_at' => null]);
        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();
        $this->assertNotNull($userB->fresh()->onboarding_completed_at);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.onboarding_completed', true);

        // 3. Updating OJT policy to v2 auto-completes onboarding.
        $userC = $this->actingAsStudent(['onboarding_completed_at' => null]);
        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 500 * 60]))
            ->assertOk()
            ->assertJsonPath('data.active.version', 2);
        $this->assertNotNull($userC->fresh()->onboarding_completed_at);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.onboarding_completed', true);
    }
}
