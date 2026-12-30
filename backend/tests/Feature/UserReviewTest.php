<?php

namespace Tests\Feature;

use App\Models\UserReview;
use App\Notifications\QueuedReviewSubmittedAlert;
use App\Services\UserReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class UserReviewTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_64 = 'iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAIAAAAlC+aJAAAAgElEQVR4nNXOMREAIBDAsNKRmRn/MhHxA9coyNrnUiZxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEufvwNQDkA0AvIhWp7UAAAAASUVORK5CYII=';

    public function test_public_reviews_endpoint_is_stateless_and_only_exposes_approved_public_fields(): void
    {
        $initial = $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.count', 0)
            ->assertJsonPath('meta.average_rating', null);

        $this->assertEmpty($initial->headers->getCookies());

        $approvedAuthor = $this->makeUser(['name' => 'Maria Clara', 'email' => 'maria.private@example.com']);
        $pendingAuthor = $this->makeUser(['name' => 'Pending Intern', 'email' => 'pending@example.com']);
        $rejectedAuthor = $this->makeUser(['name' => 'Rejected Intern', 'email' => 'rejected@example.com']);

        UserReview::forceCreate([
            'user_id' => $approvedAuthor->id,
            'rating' => 5,
            'headline' => 'Clean DTR exports',
            'body' => 'Saved me hours every cutoff when preparing my signed DTR sheet.',
            'display_name' => 'Maria C.',
            'display_context' => 'BSIT · State College',
            'status' => UserReview::STATUS_APPROVED,
            'moderated_at' => now(),
        ]);

        UserReview::forceCreate([
            'user_id' => $pendingAuthor->id,
            'rating' => 4,
            'body' => 'Still waiting for approval before showing publicly.',
            'display_name' => 'Pending I.',
            'status' => UserReview::STATUS_PENDING,
        ]);

        UserReview::forceCreate([
            'user_id' => $rejectedAuthor->id,
            'rating' => 2,
            'body' => 'Hidden spam review that should never appear publicly.',
            'display_name' => 'Hidden U.',
            'status' => UserReview::STATUS_REJECTED,
            'moderated_at' => now(),
        ]);

        app(UserReviewService::class)->forgetPublicCache();

        $response = $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('meta.average_rating', 5)
            ->assertJsonPath('data.0.display_name', 'Maria C.')
            ->assertJsonPath('data.0.display_context', 'BSIT · State College')
            ->assertJsonPath('data.0.headline', 'Clean DTR exports')
            ->assertJsonMissingPath('data.0.user_id')
            ->assertJsonMissingPath('data.0.email');

        $this->assertStringNotContainsString('maria.private@example.com', (string) $response->getContent());
    }

    public function test_user_can_submit_edit_moderate_and_delete_review_with_cache_invalidation(): void
    {
        Notification::fake();
        config([
            'services.reviews.moderation_email' => 'ops@example.com',
            'app.url' => 'https://dutytracker.example.com',
            'app.frontend_url' => 'https://dutytracker.example.com',
        ]);

        $user = $this->actingAsStudent(['name' => 'Alfie Polacas', 'email' => 'alfie@example.com']);

        // Before completing a session: no review, can_prompt is false.
        $this->getJson('/api/profile/review')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.completed_sessions', 0)
            ->assertJsonPath('meta.can_prompt', false);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.has_review', false);

        // Complete 1 session -> can_prompt flips true.
        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();
        $this->setNow('2026-01-05 05:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $this->getJson('/api/profile/review')
            ->assertOk()
            ->assertJsonPath('meta.completed_sessions', 1)
            ->assertJsonPath('meta.can_prompt', true);

        // Validation guards.
        $this->putJson('/api/profile/review', [
            'rating' => 6,
            'body' => 'Too short',
            'display_name' => 'A',
        ])->assertUnprocessable()->assertJsonValidationErrors(['rating', 'body', 'display_name']);

        // Submit review -> 201 pending + queued moderation email (cannot self-approve via payload).
        $created = $this->putJson('/api/profile/review', [
            'rating' => 5,
            'headline' => 'Best OJT companion',
            'body' => 'Server timestamps and instant PDF DTR exports made my internship tracking effortless.',
            'display_name' => 'Alfie P.',
            'display_context' => 'BSIT · Cor Jesu College',
            'status' => 'approved',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.display_name', 'Alfie P.');

        $reviewId = $created->json('data.id');
        $this->assertDatabaseHas('audit_logs', ['action' => 'review.submitted', 'user_id' => $user->id]);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.has_review', true);

        $approveUrl = '';
        $rejectUrl = '';
        Notification::assertSentOnDemand(
            QueuedReviewSubmittedAlert::class,
            function (QueuedReviewSubmittedAlert $notification, array $channels, AnonymousNotifiable $notifiable) use (&$approveUrl, &$rejectUrl): bool {
                $this->assertSame('ops@example.com', $notifiable->routes['mail']);
                $approveUrl = $notification->approveUrl;
                $rejectUrl = $notification->rejectUrl;

                $mail = $notification->toMail($notifiable);
                $html = (string) $mail->render();
                $this->assertStringContainsString('Approve &amp; publish', $html);
                $this->assertStringContainsString('Hide review', $html);
                $this->assertStringContainsString('Best OJT companion', $html);

                return true;
            },
        );
        $this->assertNotSame('', $approveUrl);
        $this->assertNotSame('', $rejectUrl);

        // Pending review is not yet visible publicly.
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');

        // Approve via signed URL (JSON mode) -> visible publicly and cached.
        $approvePath = (string) parse_url($approveUrl, PHP_URL_PATH).'?'.(string) parse_url($approveUrl, PHP_URL_QUERY);
        $this->getJson($approvePath)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reviewId);

        // Editing an approved review resets it to pending and immediately flushes public cache.
        Notification::fake();
        $this->putJson('/api/profile/review', [
            'rating' => 4,
            'headline' => 'Updated headline',
            'body' => 'Still great after two months of daily logs and narrative journal exports.',
            'display_name' => 'OJT Intern',
            'display_context' => '',
        ])->assertOk()
            ->assertJsonPath('data.id', $reviewId)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.display_name', 'OJT Intern')
            ->assertJsonPath('data.display_context', null);

        $this->assertSame(1, UserReview::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'review.updated', 'user_id' => $user->id]);
        Notification::assertSentOnDemand(QueuedReviewSubmittedAlert::class);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');

        // Re-approve, then delete -> deletes row, logs audit, and flushes public cache.
        app(UserReviewService::class)->moderate(UserReview::findOrFail($reviewId), 'approve');
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson('/api/profile/review')->assertOk();
        $this->assertDatabaseCount('user_reviews', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'review.deleted', 'user_id' => $user->id]);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_signed_moderation_links_validate_signatures_and_redirect_browsers(): void
    {
        config(['app.frontend_url' => 'https://dutytracker.example.com']);

        $user = $this->makeUser();
        $review = UserReview::forceCreate([
            'user_id' => $user->id,
            'rating' => 5,
            'body' => 'Clean mobile PWA and fast daily attendance logging.',
            'display_name' => 'Student A.',
            'status' => UserReview::STATUS_PENDING,
        ]);

        // Tampered or unsigned requests are forbidden.
        $this->get("/api/reviews/moderate/{$review->id}/approve?expires=9999999999&signature=invalid")
            ->assertForbidden();

        $service = app(UserReviewService::class);
        $approveUrl = $service->signedModerationUrl($review, 'approve');
        $approveRelative = (string) parse_url($approveUrl, PHP_URL_PATH).'?'.(string) parse_url($approveUrl, PHP_URL_QUERY);

        $this->get($approveRelative)
            ->assertRedirect('https://dutytracker.example.com/?review_moderated=approved');

        $this->assertSame(UserReview::STATUS_APPROVED, $review->fresh()->status);

        $rejectUrl = $service->signedModerationUrl($review, 'reject');
        $rejectRelative = (string) parse_url($rejectUrl, PHP_URL_PATH).'?'.(string) parse_url($rejectUrl, PHP_URL_QUERY);

        $this->get($rejectRelative)
            ->assertRedirect('https://dutytracker.example.com/?review_moderated=rejected');

        $this->assertSame(UserReview::STATUS_REJECTED, $review->fresh()->status);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_ojt_reviews_cli_lists_approves_rejects_and_deletes_reviews(): void
    {
        $user = $this->makeUser(['email' => 'cli@example.com']);
        $review = UserReview::forceCreate([
            'user_id' => $user->id,
            'rating' => 5,
            'headline' => 'CLI tested',
            'body' => 'Works great on both desktop and mobile browsers.',
            'display_name' => 'CLI Intern',
            'status' => UserReview::STATUS_PENDING,
        ]);

        $this->artisan('ojt:reviews', ['--status' => 'pending'])
            ->expectsOutputToContain('CLI Intern')
            ->assertSuccessful();

        $this->artisan('ojt:reviews', ['--approve' => $review->id])->assertSuccessful();
        $this->assertSame(UserReview::STATUS_APPROVED, $review->fresh()->status);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(1, 'data');

        $this->artisan('ojt:reviews', ['--reject' => $review->id])->assertSuccessful();
        $this->assertSame(UserReview::STATUS_REJECTED, $review->fresh()->status);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');

        $this->artisan('ojt:reviews', ['--delete' => $review->id])->assertSuccessful();
        $this->assertDatabaseCount('user_reviews', 0);
    }

    public function test_account_archive_includes_review_and_account_deletion_removes_review_from_public_cache(): void
    {
        $user = $this->actingAsStudent(['password' => 'secret123']);

        $review = UserReview::forceCreate([
            'user_id' => $user->id,
            'rating' => 5,
            'headline' => 'Exportable review',
            'body' => 'Everything stays accurate and exportable whenever my coordinator asks.',
            'display_name' => 'Export Intern',
            'status' => UserReview::STATUS_APPROVED,
            'moderated_at' => now(),
        ]);

        app(UserReviewService::class)->forgetPublicCache();
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(1, 'data');

        $exportResponse = $this->get('/api/profile/export')->assertOk();
        $zipPath = tempnam(sys_get_temp_dir(), 'ojt-review-zip-');
        $this->assertIsString($zipPath);
        file_put_contents($zipPath, $exportResponse->streamedContent());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $exportedReview = json_decode((string) $zip->getFromName('review.json'), true);
        $zip->close();
        @unlink($zipPath);

        $this->assertSame(1, $manifest['counts']['reviews']);
        $this->assertSame($review->id, $exportedReview['id']);
        $this->assertSame('Exportable review', $exportedReview['headline']);

        $this->deleteJson('/api/profile', [
            'current_password' => 'secret123',
            'confirmation' => 'DELETE',
        ])->assertOk();

        $this->assertDatabaseCount('user_reviews', 0);
        $this->getJson('/api/reviews')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_guests_cannot_access_review_or_onboarding_mutation_endpoints(): void
    {
        $this->getJson('/api/profile/review')->assertUnauthorized();
        $this->putJson('/api/profile/review', [])->assertUnauthorized();
        $this->deleteJson('/api/profile/review')->assertUnauthorized();
        $this->postJson('/api/profile/onboarding/complete')->assertUnauthorized();
    }

    public function test_public_review_avatar_requires_opt_in_and_approval_and_flushes_cache_on_avatar_changes(): void
    {
        Storage::fake('local');
        config(['filesystems.avatar_disk' => 'local']);

        $user = $this->actingAsStudent();
        $pngBytes = base64_decode(self::TINY_PNG_64, true);
        $this->assertIsString($pngBytes);

        $this->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('intern.png', $pngBytes),
        ])->assertOk();

        // 1. Default submission (show_avatar omitted -> false): even after approval, avatar stays private.
        $reviewId = $this->putJson('/api/profile/review', [
            'rating' => 5,
            'headline' => 'Great tracker',
            'body' => 'Super clean daily time log and effortless 15-day DTR PDF exports.',
            'display_name' => 'Alfie P.',
            'display_context' => 'BSIT · Cor Jesu College',
        ])->assertCreated()
            ->assertJsonPath('data.show_avatar', false)
            ->json('data.id');

        $review = UserReview::findOrFail($reviewId);
        app(UserReviewService::class)->moderate($review, 'approve');

        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('data.0.avatar_url', null);
        $this->get("/api/reviews/{$reviewId}/avatar")->assertNotFound();

        // 2. Opting in resets to pending -> avatar endpoint remains 404 until approved.
        $this->putJson('/api/profile/review', [
            'rating' => 5,
            'headline' => 'Great tracker',
            'body' => 'Super clean daily time log and effortless 15-day DTR PDF exports.',
            'display_name' => 'Alfie P.',
            'display_context' => 'BSIT · Cor Jesu College',
            'show_avatar' => true,
        ])->assertOk()
            ->assertJsonPath('data.show_avatar', true)
            ->assertJsonPath('data.status', 'pending');

        $this->get("/api/reviews/{$reviewId}/avatar")->assertNotFound();

        // 3. Approve -> public reviews exposes review-scoped avatar_url and streams statelessly.
        app(UserReviewService::class)->moderate($review->fresh(), 'approve');

        $listing = $this->getJson('/api/reviews')->assertOk();
        $avatarUrl = $listing->json('data.0.avatar_url');
        $this->assertIsString($avatarUrl);
        $this->assertStringStartsWith("/api/reviews/{$reviewId}/avatar?v=", $avatarUrl);
        $this->assertArrayNotHasKey('user_id', $listing->json('data.0'));

        auth()->logout();
        $stream = $this->get($avatarUrl)->assertOk();
        $this->assertStringStartsWith('image/', (string) $stream->headers->get('content-type'));
        $this->assertSame('nosniff', $stream->headers->get('x-content-type-options'));
        $this->assertStringContainsString("default-src 'none'", (string) $stream->headers->get('content-security-policy'));
        $this->assertEmpty($stream->headers->getCookies());

        // 4. Deleting profile photo flushes public cache and stops serving the review avatar immediately.
        $this->actingAs($user->fresh(), 'web');
        $this->deleteJson('/api/profile/avatar')->assertOk();

        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('data.0.avatar_url', null);
        $this->get("/api/reviews/{$reviewId}/avatar")->assertNotFound();

        // 5. Re-upload avatar, then hiding review or suspending author blocks avatar endpoint.
        $this->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('intern2.png', $pngBytes),
        ])->assertOk();
        $this->get("/api/reviews/{$reviewId}/avatar")->assertOk();

        app(UserReviewService::class)->moderate($review->fresh(), 'reject');
        $this->get("/api/reviews/{$reviewId}/avatar")->assertNotFound();

        app(UserReviewService::class)->moderate($review->fresh(), 'approve');
        $this->get("/api/reviews/{$reviewId}/avatar")->assertOk();

        $user->forceFill(['suspended_at' => now()])->save();
        $this->get("/api/reviews/{$reviewId}/avatar")->assertNotFound();
    }
}
