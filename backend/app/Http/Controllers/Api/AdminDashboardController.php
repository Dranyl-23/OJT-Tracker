<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReviewResource;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\UserReview;
use App\Services\UserReviewService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly UserReviewService $reviews,
    ) {}

    /**
     * Aggregate platform metrics only — no private student records or logs.
     */
    public function overview(): JsonResponse
    {
        $totalUsers = User::query()->count();
        $verifiedUsers = User::query()->whereNotNull('email_verified_at')->count();
        $active7d = AttendanceRecord::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->distinct('user_id')
            ->count('user_id');
        $active30d = AttendanceRecord::query()
            ->where('created_at', '>=', now()->subDays(30))
            ->distinct('user_id')
            ->count('user_id');

        $completedSessions = AttendanceRecord::query()
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->count();
        $openSessions = AttendanceRecord::query()
            ->where('status', AttendanceRecord::STATUS_OPEN)
            ->count();

        $counts = $this->reviews->statusCounts();
        $avgApproved = $counts['approved'] > 0
            ? round((float) UserReview::query()
                ->where('status', UserReview::STATUS_APPROVED)
                ->avg('rating'), 1)
            : null;

        return response()->json([
            'data' => [
                'users' => [
                    'total' => $totalUsers,
                    'verified' => $verifiedUsers,
                    'active_last_7_days' => $active7d,
                    'active_last_30_days' => $active30d,
                ],
                'sessions' => [
                    'total_completed' => $completedSessions,
                    'open_now' => $openSessions,
                ],
                'reviews' => [
                    ...$counts,
                    'average_approved_rating' => $avgApproved,
                ],
            ],
        ]);
    }

    public function reviews(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        $status = $validated['status'] ?? UserReview::STATUS_PENDING;
        $search = trim((string) ($validated['q'] ?? ''));
        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = UserReview::query()
            ->with([
                'user' => static function ($userQuery): void {
                    $userQuery->withCount([
                        'attendanceRecords as completed_sessions_count' => static function ($attendanceQuery): void {
                            $attendanceQuery->where('status', AttendanceRecord::STATUS_COMPLETED);
                        },
                    ]);
                },
            ]);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = SqlLike::contains($search);
            $query->where(static function ($nested) use ($like): void {
                $nested
                    ->where('display_name', 'like', $like)
                    ->orWhere('display_context', 'like', $like)
                    ->orWhere('headline', 'like', $like)
                    ->orWhere('body', 'like', $like)
                    ->orWhereHas('user', static function ($userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $paginator = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return AdminReviewResource::collection($paginator)->additional([
            'meta' => [
                'counts' => $this->reviews->statusCounts(),
            ],
        ]);
    }

    public function moderate(Request $request, UserReview $review): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->reviews->moderate($review, $validated['decision'], $actor);

        $updated->load([
            'user' => static function ($userQuery): void {
                $userQuery->withCount([
                    'attendanceRecords as completed_sessions_count' => static function ($attendanceQuery): void {
                        $attendanceQuery->where('status', AttendanceRecord::STATUS_COMPLETED);
                    },
                ]);
            },
        ]);

        return response()->json([
            'data' => (new AdminReviewResource($updated))->resolve(),
            'meta' => [
                'counts' => $this->reviews->statusCounts(),
            ],
            'message' => $validated['decision'] === 'approve'
                ? 'Review approved and published to the homepage.'
                : 'Review hidden from the homepage.',
        ]);
    }

    public function destroy(Request $request, UserReview $review): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->reviews->deleteByAdmin($review, $actor);

        return response()->json([
            'message' => 'Review permanently deleted.',
            'meta' => [
                'counts' => $this->reviews->statusCounts(),
            ],
        ]);
    }
}
