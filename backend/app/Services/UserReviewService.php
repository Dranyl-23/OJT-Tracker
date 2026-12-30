<?php

namespace App\Services;

use App\Http\Resources\PublicReviewResource;
use App\Models\User;
use App\Models\UserReview;
use App\Notifications\QueuedReviewSubmittedAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Throwable;

class UserReviewService
{
    public const PUBLIC_CACHE_KEY = 'ojt:reviews:public:v2';

    private const CACHE_TTL_SECONDS = 600;

    private const PUBLIC_LIMIT = 12;

    public function __construct(
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Publicly visible approved reviews + aggregate stats, cached briefly for LandingPage loads.
     *
     * @return array{reviews: array<int, array<string, mixed>>, meta: array{count: int, average_rating: float|null}}
     */
    public function publicListing(): array
    {
        try {
            /** @var array{reviews: array<int, array<string, mixed>>, meta: array{count: int, average_rating: float|null}} */
            return Cache::remember(
                self::PUBLIC_CACHE_KEY,
                self::CACHE_TTL_SECONDS,
                fn (): array => $this->queryPublicListing(),
            );
        } catch (Throwable) {
            return $this->queryPublicListing();
        }
    }

    /**
     * Create or update a user's single review. Edits reset status to pending until re-approved.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{review: UserReview, created: bool}
     */
    public function upsert(User $user, array $attributes): array
    {
        $existing = UserReview::query()->where('user_id', $user->id)->first();
        $created = $existing === null;
        $before = $existing ? $this->auditSnapshot($existing) : null;
        $wasApproved = $existing?->status === UserReview::STATUS_APPROVED;

        $review = $existing ?? new UserReview;
        $review->user_id = $user->id;
        $review->rating = (int) $attributes['rating'];
        $review->headline = ($attributes['headline'] ?? null) !== '' ? $attributes['headline'] : null;
        $review->body = (string) $attributes['body'];
        $review->display_name = (string) $attributes['display_name'];
        $review->display_context = ($attributes['display_context'] ?? null) !== '' ? $attributes['display_context'] : null;
        $review->show_avatar = array_key_exists('show_avatar', $attributes)
            ? (bool) $attributes['show_avatar']
            : (bool) ($existing?->show_avatar ?? false);
        $review->status = UserReview::STATUS_PENDING;
        $review->moderated_at = null;
        $review->save();

        $this->audit->log(
            $user,
            $created ? 'review.submitted' : 'review.updated',
            $review,
            $before,
            $this->auditSnapshot($review),
        );

        if ($wasApproved) {
            $this->forgetPublicCache();
        }

        $this->dispatchModerationAlert($user, $review, ! $created);

        return ['review' => $review, 'created' => $created];
    }

    public function deleteForUser(User $user): bool
    {
        $review = UserReview::query()->where('user_id', $user->id)->first();
        if (! $review) {
            return false;
        }

        $before = $this->auditSnapshot($review);
        $wasApproved = $review->status === UserReview::STATUS_APPROVED;
        $review->delete();

        $this->audit->log($user, 'review.deleted', $review, $before, null);

        if ($wasApproved) {
            $this->forgetPublicCache();
        }

        return true;
    }

    public function moderate(UserReview $review, string $decision, ?User $actor = null): UserReview
    {
        $before = $this->auditSnapshot($review);
        $status = $decision === 'approve'
            ? UserReview::STATUS_APPROVED
            : UserReview::STATUS_REJECTED;

        $review->status = $status;
        $review->moderated_at = now();
        $review->save();

        if ($actor !== null) {
            $action = $decision === 'approve' ? 'admin.review_approved' : 'admin.review_rejected';
            $this->audit->log($actor, $action, $review, $before, $this->auditSnapshot($review), $actor->id);
        }

        $this->forgetPublicCache();

        return $review;
    }

    public function deleteByAdmin(UserReview $review, User $actor): void
    {
        $before = $this->auditSnapshot($review);
        $wasApproved = $review->status === UserReview::STATUS_APPROVED;

        $review->delete();

        $this->audit->log($actor, 'admin.review_deleted', $review, $before, null, $actor->id);

        if ($wasApproved) {
            $this->forgetPublicCache();
        }
    }

    /**
     * Update operator-only metadata (featured/pinned status and internal moderation notes).
     *
     * @param  array{is_featured?: bool, admin_notes?: string|null}  $attributes
     */
    public function updateModerationMeta(UserReview $review, array $attributes, User $actor): UserReview
    {
        $before = [
            'is_featured' => (bool) $review->is_featured,
            'admin_notes' => $review->admin_notes,
        ];

        $featuredChanged = false;
        if (array_key_exists('is_featured', $attributes)) {
            $nextFeatured = (bool) $attributes['is_featured'];
            $featuredChanged = $nextFeatured !== (bool) $review->is_featured;
            $review->is_featured = $nextFeatured;
        }

        if (array_key_exists('admin_notes', $attributes)) {
            $note = $attributes['admin_notes'];
            $review->admin_notes = $note !== null && trim((string) $note) !== '' ? trim((string) $note) : null;
        }

        $review->save();

        $after = [
            'is_featured' => (bool) $review->is_featured,
            'admin_notes' => $review->admin_notes,
        ];

        if ($before !== $after) {
            $this->audit->log($actor, 'admin.review_updated', $review, $before, $after, $actor->id);
        }

        if ($featuredChanged && $review->status === UserReview::STATUS_APPROVED) {
            $this->forgetPublicCache();
        }

        return $review;
    }

    /**
     * @return array{pending: int, approved: int, rejected: int, total: int}
     */
    public function statusCounts(): array
    {
        $rows = UserReview::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $pending = (int) ($rows[UserReview::STATUS_PENDING] ?? 0);
        $approved = (int) ($rows[UserReview::STATUS_APPROVED] ?? 0);
        $rejected = (int) ($rows[UserReview::STATUS_REJECTED] ?? 0);

        return [
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
            'total' => $pending + $approved + $rejected,
        ];
    }

    public function forgetPublicCache(): void
    {
        try {
            Cache::forget(self::PUBLIC_CACHE_KEY);
        } catch (Throwable) {
            // Non-fatal if cache backend is temporarily unavailable.
        }
    }

    public function moderationEmail(): string
    {
        return trim((string) config('services.reviews.moderation_email', ''));
    }

    /**
     * Build a signed moderation URL using relative signatures prefixed with APP_URL
     * so reverse proxies (Cloudflare Tunnel / Nginx) never invalidate signatures.
     */
    public function signedModerationUrl(UserReview $review, string $decision): string
    {
        $relative = URL::temporarySignedRoute(
            'reviews.moderate',
            now()->addDays(7),
            ['review' => $review->id, 'decision' => $decision],
            absolute: false,
        );

        $base = rtrim((string) config('app.url', 'http://localhost:8000'), '/');

        return $base.$relative;
    }

    private function dispatchModerationAlert(User $author, UserReview $review, bool $isEdit): void
    {
        $recipient = $this->moderationEmail();
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Notification::route('mail', $recipient)->notify(new QueuedReviewSubmittedAlert(
                reviewId: $review->id,
                rating: (int) $review->rating,
                displayName: $review->display_name,
                displayContext: $review->display_context,
                headline: $review->headline,
                body: $review->body,
                authorEmail: $author->email,
                isEdit: $isEdit,
                approveUrl: $this->signedModerationUrl($review, 'approve'),
                rejectUrl: $this->signedModerationUrl($review, 'reject'),
            ));
        } catch (Throwable) {
            // Never fail a user's review submission if outbound mail is temporarily unavailable.
        }
    }

    /**
     * @return array{reviews: array<int, array<string, mixed>>, meta: array{count: int, average_rating: float|null}}
     */
    private function queryPublicListing(): array
    {
        $stats = UserReview::query()
            ->where('status', UserReview::STATUS_APPROVED)
            ->selectRaw('COUNT(*) as total_count, AVG(rating) as avg_rating')
            ->first();

        $total = (int) ($stats?->total_count ?? 0);
        if ($total === 0) {
            return [
                'reviews' => [],
                'meta' => [
                    'count' => 0,
                    'average_rating' => null,
                ],
            ];
        }

        $rows = UserReview::query()
            ->where('status', UserReview::STATUS_APPROVED)
            ->with(['user:id,avatar_path,avatar_updated_at,suspended_at'])
            ->orderByDesc('is_featured')
            ->orderByDesc('moderated_at')
            ->orderByDesc('updated_at')
            ->limit(self::PUBLIC_LIMIT)
            ->get();

        return [
            'reviews' => PublicReviewResource::collection($rows)->resolve(),
            'meta' => [
                'count' => $total,
                'average_rating' => round((float) $stats->avg_rating, 1),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(UserReview $review): array
    {
        return [
            'rating' => (int) $review->rating,
            'headline' => $review->headline,
            'body' => $review->body,
            'display_name' => $review->display_name,
            'display_context' => $review->display_context,
            'show_avatar' => (bool) $review->show_avatar,
            'status' => $review->status,
        ];
    }
}
