<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\UserReview;
use App\Services\AnnouncementService;
use App\Services\AuditLogService;
use App\Services\OjtPolicyService;
use App\Services\UserReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(string $email = 'admin@example.com'): User
    {
        $admin = $this->makeUser(['name' => 'Operator Admin', 'email' => $email]);
        $admin->role = User::ROLE_ADMIN;
        $admin->save();

        return $admin;
    }

    public function test_guests_and_students_cannot_access_new_admin_console_endpoints(): void
    {
        $student = $this->makeUser(['email' => 'student@example.com']);
        $review = UserReview::forceCreate([
            'user_id' => $student->id,
            'rating' => 5,
            'body' => 'Solid OJT tracker.',
            'display_name' => 'Student S.',
            'status' => UserReview::STATUS_PENDING,
        ]);
        $announcement = Announcement::create([
            'title' => 'Notice',
            'body' => 'Maintenance notice.',
            'tone' => Announcement::TONE_INFO,
            'audience' => Announcement::AUDIENCE_AUTHENTICATED,
            'is_active' => true,
        ]);

        // Guests get 401.
        $this->patchJson("/api/admin/reviews/{$review->id}/meta", ['is_featured' => true])->assertUnauthorized();
        $this->getJson('/api/admin/system')->assertUnauthorized();
        $this->postJson('/api/admin/failed-jobs/retry-all')->assertUnauthorized();
        $this->deleteJson('/api/admin/failed-jobs')->assertUnauthorized();
        $this->getJson('/api/admin/announcements')->assertUnauthorized();
        $this->postJson('/api/admin/announcements', ['title' => 'X', 'body' => 'Y', 'tone' => 'info', 'audience' => 'all'])->assertUnauthorized();
        $this->putJson("/api/admin/announcements/{$announcement->id}", ['title' => 'X', 'body' => 'Y', 'tone' => 'info', 'audience' => 'all'])->assertUnauthorized();
        $this->deleteJson("/api/admin/announcements/{$announcement->id}")->assertUnauthorized();
        $this->getJson('/api/admin/audit-logs')->assertUnauthorized();

        // Students get 403.
        $this->actingAs($student, 'web');
        $this->patchJson("/api/admin/reviews/{$review->id}/meta", ['is_featured' => true])->assertForbidden();
        $this->getJson('/api/admin/system')->assertForbidden();
        $this->postJson('/api/admin/failed-jobs/retry-all')->assertForbidden();
        $this->deleteJson('/api/admin/failed-jobs')->assertForbidden();
        $this->getJson('/api/admin/announcements')->assertForbidden();
        $this->postJson('/api/admin/announcements', ['title' => 'X', 'body' => 'Y', 'tone' => 'info', 'audience' => 'all'])->assertForbidden();
        $this->putJson("/api/admin/announcements/{$announcement->id}", ['title' => 'X', 'body' => 'Y', 'tone' => 'info', 'audience' => 'all'])->assertForbidden();
        $this->deleteJson("/api/admin/announcements/{$announcement->id}")->assertForbidden();
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    public function test_overview_returns_growth_series_and_system_summary(): void
    {
        $admin = $this->makeAdmin();
        $intern = $this->makeUser(['email' => 'intern@example.com']);
        $policy = app(OjtPolicyService::class)->activeFor($intern);

        $today = now('UTC')->toDateString();
        $twoDaysAgo = now('UTC')->subDays(2)->toDateString();

        foreach ([$twoDaysAgo, $today] as $date) {
            AttendanceRecord::create([
                'user_id' => $intern->id,
                'ojt_term_id' => $policy->ojt_term_id,
                'ojt_policy_id' => $policy->id,
                'attendance_date' => $date,
                'time_in_at' => now('UTC')->subHours(9),
                'time_out_at' => now('UTC')->subHour(),
                'status' => AttendanceRecord::STATUS_COMPLETED,
                'gross_minutes' => 480,
                'break_minutes' => 60,
                'net_minutes' => 420,
                'rendered_minutes' => 420,
                'regular_minutes' => 420,
                'overtime_minutes' => 0,
            ]);
        }

        Announcement::create([
            'title' => 'Live update',
            'body' => 'New reports shipped.',
            'tone' => Announcement::TONE_SUCCESS,
            'audience' => Announcement::AUDIENCE_ALL,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web');

        $response = $this->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonCount(8, 'data.growth.weekly_signups')
            ->assertJsonCount(8, 'data.growth.weekly_active_users')
            ->assertJsonCount(14, 'data.growth.daily_sessions')
            ->assertJsonPath('data.system.failed_jobs', 0)
            ->assertJsonPath('data.system.active_announcements', 1);

        $signups = $response->json('data.growth.weekly_signups');
        $active = $response->json('data.growth.weekly_active_users');
        $daily = $response->json('data.growth.daily_sessions');

        // Current week is the last bucket (index 7): admin + intern = 2 signups, 1 active intern.
        $this->assertSame(2, $signups[7]['count']);
        $this->assertSame(1, $active[7]['count']);
        // Today is index 13, 2 days ago is index 11.
        $this->assertSame(1, $daily[13]['count']);
        $this->assertSame(1, $daily[11]['count']);
    }

    public function test_review_pinning_orders_featured_first_and_keeps_admin_notes_private(): void
    {
        $admin = $this->makeAdmin();
        $olderAuthor = $this->makeUser(['email' => 'older@example.com']);
        $newerAuthor = $this->makeUser(['email' => 'newer@example.com']);

        $older = UserReview::forceCreate([
            'user_id' => $olderAuthor->id,
            'rating' => 5,
            'headline' => 'Older standout review',
            'body' => 'Used it through my entire 500-hour internship.',
            'display_name' => 'Older O.',
            'status' => UserReview::STATUS_APPROVED,
            'moderated_at' => now()->subDays(5),
        ]);

        $newer = UserReview::forceCreate([
            'user_id' => $newerAuthor->id,
            'rating' => 5,
            'headline' => 'Newer review',
            'body' => 'Super clean break math and PDF export.',
            'display_name' => 'Newer N.',
            'status' => UserReview::STATUS_APPROVED,
            'moderated_at' => now()->subHour(),
        ]);

        app(UserReviewService::class)->forgetPublicCache();

        // Before pinning, newer review comes first.
        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id);

        // Pin older review + add private admin_notes.
        $this->actingAs($admin, 'web');
        $this->patchJson("/api/admin/reviews/{$older->id}/meta", [
            'is_featured' => true,
            'admin_notes' => 'INTERNAL_ONLY_VERIFIED_COHORT_2026',
        ])
            ->assertOk()
            ->assertJsonPath('data.is_featured', true)
            ->assertJsonPath('data.admin_notes', 'INTERNAL_ONLY_VERIFIED_COHORT_2026');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.review_updated',
            'actor_id' => $admin->id,
            'auditable_id' => $older->id,
        ]);

        // Public cache is flushed immediately; pinned review is now first and admin_notes is never leaked.
        $publicResponse = $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('data.0.id', $older->id)
            ->assertJsonPath('data.0.is_featured', true)
            ->assertJsonPath('data.1.id', $newer->id)
            ->assertJsonPath('data.1.is_featured', false);

        $this->assertStringNotContainsString('INTERNAL_ONLY_VERIFIED_COHORT_2026', (string) $publicResponse->getContent());
        $this->assertArrayNotHasKey('admin_notes', $publicResponse->json('data.0'));
    }

    public function test_system_health_and_failed_jobs_retry_delete_and_flush(): void
    {
        $admin = $this->makeAdmin();
        config(['queue.default' => 'database']);

        $uuidOne = (string) Str::uuid();
        $uuidTwo = (string) Str::uuid();
        $uuidThree = (string) Str::uuid();

        foreach ([$uuidOne, $uuidTwo, $uuidThree] as $idx => $uuid) {
            DB::table('failed_jobs')->insert([
                'uuid' => $uuid,
                'connection' => 'database',
                'queue' => 'default',
                'payload' => json_encode([
                    'uuid' => $uuid,
                    'displayName' => "App\\Jobs\\SampleNotificationJob{$idx}",
                    'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                    'data' => [],
                ]),
                'exception' => "RuntimeException: Simulated SMTP timeout #{$idx}\n#0 /var/www/html/app/Mail.php(42)",
                'failed_at' => now(),
            ]);
        }

        $this->actingAs($admin, 'web');

        $sysResponse = $this->getJson('/api/admin/system')
            ->assertOk()
            ->assertJsonPath('data.health.database', 'ok')
            ->assertJsonPath('data.counts.failed_jobs', 3)
            ->assertJsonCount(3, 'data.failed_jobs.data');

        // Ensure no secrets or env passwords leak in runtime payload.
        $runtime = $sysResponse->json('data.runtime');
        $this->assertArrayHasKey('php_version', $runtime);
        $this->assertArrayHasKey('laravel_version', $runtime);
        $this->assertArrayNotHasKey('app_key', $runtime);

        // Retry single failed job -> moved back to jobs table & removed from failed_jobs.
        $this->postJson("/api/admin/failed-jobs/{$uuidOne}/retry")->assertOk();
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuidOne]);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.failed_job_retried', 'actor_id' => $admin->id]);

        // Delete single failed job -> removed without re-queuing.
        $this->deleteJson("/api/admin/failed-jobs/{$uuidTwo}")->assertOk();
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuidTwo]);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.failed_job_deleted', 'actor_id' => $admin->id]);

        // Retry all remaining -> moves uuidThree to jobs table.
        $this->postJson('/api/admin/failed-jobs/retry-all')->assertOk();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.failed_jobs_retried_all', 'actor_id' => $admin->id]);

        // Insert another failed job and flush all.
        $uuidFour = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuidFour,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['uuid' => $uuidFour, 'displayName' => 'App\\Jobs\\FlushMe']),
            'exception' => 'RuntimeException: Flush test',
            'failed_at' => now(),
        ]);
        $this->deleteJson('/api/admin/failed-jobs')->assertOk();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.failed_jobs_flushed', 'actor_id' => $admin->id]);
    }

    public function test_announcements_crud_schedule_audience_filtering_and_cache_invalidation(): void
    {
        $admin = $this->makeAdmin();
        app(AnnouncementService::class)->forgetCache();

        $this->actingAs($admin, 'web');

        // 1. Public + authenticated active banner
        $publicBanner = $this->postJson('/api/admin/announcements', [
            'title' => 'Public release note',
            'body' => 'Version 2 is live for everyone.',
            'tone' => 'success',
            'audience' => 'all',
            'is_active' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_live_now', true)
            ->json('data');

        // 2. Authenticated-only banner
        $appOnlyBanner = $this->postJson('/api/admin/announcements', [
            'title' => 'Intern reminder',
            'body' => 'Export your monthly DTR before Friday.',
            'tone' => 'info',
            'audience' => 'authenticated',
            'is_active' => true,
        ])
            ->assertCreated()
            ->json('data');

        // 3. Future-scheduled banner (must NOT appear yet)
        $this->postJson('/api/admin/announcements', [
            'title' => 'Future maintenance',
            'body' => 'Scheduled next week.',
            'tone' => 'warning',
            'audience' => 'all',
            'is_active' => true,
            'starts_at' => now()->addDays(3)->toIso8601ZuluString(),
            'ends_at' => now()->addDays(4)->toIso8601ZuluString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_live_now', false);

        // Public scope sees only audience=all that is live now (1 item).
        $this->getJson('/api/announcements/active?scope=public')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publicBanner['id']);

        // App scope sees both public + authenticated active banners (2 items).
        $this->getJson('/api/announcements/active?scope=app')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Pause the public banner -> cache immediately invalidated, public scope drops to 0.
        $this->putJson("/api/admin/announcements/{$publicBanner['id']}", [
            'title' => 'Public release note',
            'body' => 'Version 2 is live for everyone.',
            'tone' => 'success',
            'audience' => 'all',
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.is_live_now', false);

        $this->getJson('/api/announcements/active?scope=public')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Delete app-only banner -> app scope drops to 0.
        $this->deleteJson("/api/admin/announcements/{$appOnlyBanner['id']}")->assertOk();
        $this->getJson('/api/announcements/active?scope=app')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.announcement_created', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.announcement_updated', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.announcement_deleted', 'actor_id' => $admin->id]);
    }

    public function test_global_audit_log_filters_across_accounts_and_redacts_private_student_payloads(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeUser(['name' => 'Juan Intern', 'email' => 'juan@example.com']);

        $audit = app(AuditLogService::class);
        $audit->log(
            $student,
            'attendance.remarks_updated',
            null,
            ['remarks' => 'TOP_SECRET_STUDENT_DIARY_BEFORE'],
            ['remarks' => 'TOP_SECRET_STUDENT_DIARY_AFTER'],
            $student->id,
        );
        $audit->log(
            $admin,
            'admin.user_email_verified',
            $student,
            ['email_verified' => false],
            ['email_verified' => true, 'target_email' => $student->email],
            $admin->id,
        );

        $this->actingAs($admin, 'web');

        // Filter attendance category -> finds event, but before/after MUST be redacted.
        $attendanceRes = $this->getJson('/api/admin/audit-logs?category=attendance')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'attendance.remarks_updated')
            ->assertJsonPath('data.0.before', null)
            ->assertJsonPath('data.0.after', null)
            ->assertJsonPath('data.0.details_redacted', true)
            ->assertJsonPath('data.0.actor.email', 'juan@example.com');

        $this->assertStringNotContainsString('TOP_SECRET_STUDENT_DIARY', (string) $attendanceRes->getContent());

        // Probing private payload text via q= must return 0 matches.
        $this->getJson('/api/admin/audit-logs?q=TOP_SECRET_STUDENT_DIARY')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Filter admin category -> full before/after snapshots are visible.
        $this->getJson('/api/admin/audit-logs?category=admin&q=operator')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'admin.user_email_verified')
            ->assertJsonPath('data.0.after.target_email', 'juan@example.com')
            ->assertJsonPath('data.0.details_redacted', false);
    }
}
