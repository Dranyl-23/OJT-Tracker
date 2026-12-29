<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\StoreReviewRequest;
use App\Http\Resources\UserReviewResource;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\UserReview;
use App\Services\UserReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(
        private readonly UserReviewService $reviews,
    ) {}

    /**
     * Publicly cached list of approved user reviews for the landing page.
     */
    public function publicIndex(): JsonResponse
    {
        $payload = $this->reviews->publicListing();

        return response()->json([
            'data' => $payload['reviews'],
            'meta' => $payload['meta'],
        ]);
    }

    /**
     * Return the authenticated user's review (if any) and prompt eligibility.
     */
    public function showMine(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $review = $user->review()->first();
        $completedSessions = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->count();

        return response()->json([
            'data' => $review ? (new UserReviewResource($review))->resolve() : null,
            'meta' => [
                'completed_sessions' => $completedSessions,
                'can_prompt' => $review === null && $completedSessions >= 1,
            ],
        ]);
    }

    public function upsert(StoreReviewRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->reviews->upsert($user, $request->validated());

        return response()->json([
            'data' => (new UserReviewResource($result['review']))->resolve(),
            'message' => $result['created']
                ? 'Thank you! Your review has been submitted and is pending approval before appearing on the homepage.'
                : 'Your review was updated and is pending re-approval before appearing on the homepage.',
        ], $result['created'] ? 201 : 200);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->reviews->deleteForUser($user);

        return response()->json([
            'message' => 'Your review has been deleted.',
        ]);
    }

    /**
     * One-click signed moderation endpoint invoked from operator emails.
     */
    public function moderate(Request $request, UserReview $review, string $decision): JsonResponse|RedirectResponse
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            abort(404);
        }

        $updated = $this->reviews->moderate($review, $decision);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => (new UserReviewResource($updated))->resolve(),
                'message' => $decision === 'approve'
                    ? 'Review approved and published to the landing page.'
                    : 'Review hidden from the landing page.',
            ]);
        }

        $frontend = rtrim((string) config('app.frontend_url', config('app.url', 'http://localhost:8080')), '/');

        return redirect()->away($frontend.'/?review_moderated='.urlencode($updated->status));
    }
}
