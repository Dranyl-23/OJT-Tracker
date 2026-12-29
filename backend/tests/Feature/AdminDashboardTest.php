<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\UserReview;
use App\Services\OjtPolicyService;
use App\Services\UserReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_regular_students_cannot_access_admin_endpoints_or_self_promote(): void
    {
        $author = $this->makeUser();
        $review = UserReview::forceCreate([
            'user_id' => $author->id,
            'rating' => 5,
            'body' => 'Great tracker for daily OJT duty logging.',
            'display_name' => 'Student A.',
            'status' => UserReview::STATUS_PENDING,
        ]);

        // Guests receive 401.
        $this->getJson('/api/admin/overview')->assertUnauthorized();
        $this->getJson('/api/admin/reviews')->assertUnauthorized();
        $this->postJson("/api/admin/reviews/{$review->id}/moderate", ['decision' => 'approve'])->assertUnauthorized();
        $this->deleteJson("/api/admin/reviews/{$review->id}")->assertUnauthorized();

        // Signed-in regular student receives 403 and cannot mass-assign role.
        $student = $this->actingAsStudent(['email' => 'student@example.com']);
        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'student')
            ->assertJsonPath('data.is_admin', false);

        $this->putJson('/api/profile', [
            'name' => 'Student Attempt',
            'email' => 'student@example.com',
            'role' => 'admin',
        ])->assertOk();
        $this->assertSame('student', $student->fresh()->role);

        $this->getJson('/api/admin/overview')->assertForbidden();
        $this->getJson('/api/admin/reviews')->assertForbidden();
        $this->postJson("/api/admin/reviews/{$review->id}/moderate", ['decision' => 'approve'])->assertForbidden();
        $this->deleteJson("/api/admin/reviews/{$review->id}")->assertForbidden();
    }

    public function test_make_admin_cli_and_admin_emails_allowlist_control_admin_access(): void
    {
        $user = $this->actingAsStudent(['email' => 'operator@example.com']);

        // Promote via CLI.
        $this->artisan('ojt:make-admin', ['email' => 'Operator@Example.com'])->assertSuccessful();
        $this->assertSame(User::ROLE_ADMIN, $user->fresh()->role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.role_updated', 'user_id' => $user->id]);

        $this->actingAs($user->fresh(), 'web');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.is_admin', true);
        $this->getJson('/api/admin/overview')->assertOk();

        // Revoke via CLI.
        $this->artisan('ojt:make-admin', ['email' => 'operator@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertSame(User::ROLE_STUDENT, $user->fresh()->role);

        $this->actingAs($user->fresh(), 'web');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.is_admin', false);
        $this->getJson('/api/admin/overview')->assertForbidden();

        // Grant via ADMIN_EMAILS config allowlist.
        config(['auth.admin_emails' => ['operator@example.com']]);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.is_admin', true);
        $this->getJson('/api/admin/overview')->assertOk();

        // When email verification is enforced, unverified allowlisted users do not get admin privileges.
        config(['auth.require_email_verification' => true]);
        $unverified = $this->makeUser(['email' => 'unverified-admin@example.com', 'email_verified_at' => null]);
        config(['auth.admin_emails' => ['unverified-admin@example.com']]);
        $this->assertFalse($unverified->isAdmin());
    }

    public function test_admin_overview_and_review_moderation_workflow_updates_public_cache_and_audits(): void
    {
        $admin = $this->makeUser(['email' => 'admin@example.com']);
        $admin->role = User::ROLE_ADMIN;
        $admin->save();

        $activeIntern = $this->makeUser(['name' => 'Maria Intern', 'email' => 'maria@example.com']);
        $policy = app(OjtPolicyService::class)->activeFor($activeIntern);

        // Give activeIntern 2 completed sessions + 1 open session (admin overview counts only aggregates).
        foreach (['2026-01-05', '2026-01-06'] as $date) {
            AttendanceRecord::create([
                'user_id' => $activeIntern->id,
                'ojt_term_id' => $policy->ojt_term_id,
                'ojt_policy_id' => $policy->id,
                'attendance_date' => $date,
                'time_in_at' => now()->subDays(2),
                'time_out_at' => now()->subDays(2)->addHours(8),
                'status' => AttendanceRecord::STATUS_COMPLETED,
                'gross_minutes' => 480,
                'break_minutes' => 60,
                'net_minutes' => 420,
                'rendered_minutes' => 420,
                'regular_minutes' => 420,
                'overtime_minutes' => 0,
                'remarks' => 'SECRET_PRIVATE_REMARK_NEVER_IN_ADMIN',
            ]);
        }

        AttendanceRecord::create([
            'user_id' => $activeIntern->id,
            'ojt_term_id' => $policy->ojt_term_id,
            'ojt_policy_id' => $policy->id,
            'attendance_date' => '2026-01-07',
            'time_in_at' => now()->subHour(),
            'status' => AttendanceRecord::STATUS_OPEN,
        ]);

        $pendingReview = UserReview::forceCreate([
            'user_id' => $activeIntern->id,
            'rating' => 5,
            'headline' => 'Clean DTR workflow',
            'body' => 'Saved hours every cutoff with automatic break math and instant PDF exports.',
            'display_name' => 'Maria I.',
            'display_context' => 'BSIT · State College',
            'status' => UserReview::STATUS_PENDING,
        ]);

        $newUser = $this->makeUser(['name' => 'Brand New', 'email' => 'new@example.com']);
        $approvedReview = UserReview::forceCreate([
            'user_id' => $newUser->id,
            'rating' => 4,
            'headline' => 'Already live',
            'body' => 'Helpful daily tracker with clean mobile PWA support.',
            'display_name' => 'Brand N.',
            'status' => UserReview::STATUS_APPROVED,
            'moderated_at' => now(),
        ]);

        app(UserReviewService::class)->forgetPublicCache();

        $this->actingAs($admin, 'web');

        // Overview returns aggregate counts and zero private student remarks.
        $overview = $this->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.users.total', 3)
            ->assertJsonPath('data.users.active_last_7_days', 1)
            ->assertJsonPath('data.sessions.total_completed', 2)
            ->assertJsonPath('data.sessions.open_now', 1)
            ->assertJsonPath('data.reviews.pending', 1)
            ->assertJsonPath('data.reviews.approved', 1)
            ->assertJsonPath('data.reviews.rejected', 0)
            ->assertJsonPath('data.reviews.average_approved_rating', 4);

        $this->assertStringNotContainsString('SECRET_PRIVATE_REMARK_NEVER_IN_ADMIN', (string) $overview->getContent());

        // Pending list includes author completed_sessions count and supports search.
        $pending = $this->getJson('/api/admin/reviews?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingReview->id)
            ->assertJsonPath('data.0.author.email', 'maria@example.com')
            ->assertJsonPath('data.0.author.completed_sessions', 2)
            ->assertJsonPath('meta.counts.pending', 1);

        $this->assertStringNotContainsString('SECRET_PRIVATE_REMARK_NEVER_IN_ADMIN', (string) $pending->getContent());

        $this->getJson('/api/admin/reviews?status=all&q=cutoff')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingReview->id);

        // Approve pending review -> published publicly, counts updated, audited.
        $this->postJson("/api/admin/reviews/{$pendingReview->id}/moderate", ['decision' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('meta.counts.pending', 0)
            ->assertJsonPath('meta.counts.approved', 2);

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.review_approved', 'actor_id' => $admin->id]);
        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.average_rating', 4.5);

        // Hide/reject previously approved review -> immediately removed from public listing.
        $this->postJson("/api/admin/reviews/{$approvedReview->id}/moderate", ['decision' => 'reject'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('meta.counts.approved', 1)
            ->assertJsonPath('meta.counts.rejected', 1);

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.review_rejected', 'actor_id' => $admin->id]);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(1, 'data');

        // Delete review -> removed from DB & public cache flushed.
        $this->deleteJson("/api/admin/reviews/{$pendingReview->id}")
            ->assertOk()
            ->assertJsonPath('meta.counts.approved', 0)
            ->assertJsonPath('meta.counts.total', 1);

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.review_deleted', 'actor_id' => $admin->id]);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');
    }
}
