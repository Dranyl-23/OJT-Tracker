<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReviewResource;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\UserReview;
use App\Services\UserReviewService;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly UserReviewService $reviews,
    ) {}

    /**
     * Aggregate platform metrics & growth series only — no private student records or logs.
     */
    public function overview(): JsonResponse
    {
        $totalUsers = User::query()->count();
        $verifiedUsers = User::query()->whereNotNull('email_verified_at')->count();
        $suspendedUsers = User::query()->whereNotNull('suspended_at')->count();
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

        $failedJobs = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $activeAnnouncements = Announcement::query()->activeNow()->count();

        return response()->json([
            'data' => [
                'users' => [
                    'total' => $totalUsers,
                    'verified' => $verifiedUsers,
                    'suspended' => $suspendedUsers,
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
                'system' => [
                    'failed_jobs' => $failedJobs,
                    'active_announcements' => $activeAnnouncements,
                ],
                'growth' => $this->buildGrowthSeries(),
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

        if ($status === UserReview::STATUS_APPROVED) {
            $query->orderByDesc('is_featured')->orderByDesc('moderated_at');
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

        $this->loadAuthorContext($updated);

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

    public function updateMeta(Request $request, UserReview $review): JsonResponse
    {
        $validated = $request->validate([
            'is_featured' => ['sometimes', 'boolean'],
            'admin_notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->reviews->updateModerationMeta($review, $validated, $actor);

        $this->loadAuthorContext($updated);

        $message = 'Review details saved.';
        if (array_key_exists('is_featured', $validated) && ! array_key_exists('admin_notes', $validated)) {
            $message = $updated->is_featured
                ? 'Review pinned to the top of the homepage.'
                : 'Review unpinned from featured spots.';
        }

        return response()->json([
            'data' => (new AdminReviewResource($updated))->resolve(),
            'message' => $message,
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

    private function loadAuthorContext(UserReview $review): void
    {
        $review->load([
            'user' => static function ($userQuery): void {
                $userQuery->withCount([
                    'attendanceRecords as completed_sessions_count' => static function ($attendanceQuery): void {
                        $attendanceQuery->where('status', AttendanceRecord::STATUS_COMPLETED);
                    },
                ]);
            },
        ]);
    }

    /**
     * Build database-agnostic (MySQL + SQLite) aggregate time-series for the Overview growth charts.
     *
     * @return array{
     *     weekly_signups: array<int, array{week_start: string, label: string, count: int}>,
     *     weekly_active_users: array<int, array{week_start: string, label: string, count: int}>,
     *     daily_sessions: array<int, array{date: string, label: string, count: int}>
     * }
     */
    private function buildGrowthSeries(): array
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $currentWeekStart = $nowUtc->startOfWeek(CarbonInterface::MONDAY);
        $eightWeeksStart = $currentWeekStart->subWeeks(7)->startOfDay();

        $signupBuckets = [];
        $activeUserSets = [];
        $weekLabels = [];

        for ($i = 7; $i >= 0; $i--) {
            $weekStart = $currentWeekStart->subWeeks($i);
            $key = $weekStart->toDateString();
            $weekLabels[$key] = $weekStart->format('M j');
            $signupBuckets[$key] = 0;
            $activeUserSets[$key] = [];
        }

        $signupTimestamps = User::query()
            ->where('created_at', '>=', $eightWeeksStart)
            ->pluck('created_at');

        foreach ($signupTimestamps as $createdAt) {
            if ($createdAt === null) {
                continue;
            }
            $bucket = CarbonImmutable::parse($createdAt, 'UTC')
                ->startOfWeek(CarbonInterface::MONDAY)
                ->toDateString();
            if (array_key_exists($bucket, $signupBuckets)) {
                $signupBuckets[$bucket]++;
            }
        }

        $attendanceActivity = AttendanceRecord::query()
            ->toBase()
            ->where('created_at', '>=', $eightWeeksStart)
            ->select(['user_id', 'created_at'])
            ->get();

        foreach ($attendanceActivity as $row) {
            if ($row->created_at === null) {
                continue;
            }
            $bucket = CarbonImmutable::parse((string) $row->created_at, 'UTC')
                ->startOfWeek(CarbonInterface::MONDAY)
                ->toDateString();
            if (array_key_exists($bucket, $activeUserSets)) {
                $activeUserSets[$bucket][(int) $row->user_id] = true;
            }
        }

        $weeklySignups = [];
        $weeklyActiveUsers = [];
        foreach ($weekLabels as $weekStart => $label) {
            $weeklySignups[] = [
                'week_start' => $weekStart,
                'label' => $label,
                'count' => $signupBuckets[$weekStart],
            ];
            $weeklyActiveUsers[] = [
                'week_start' => $weekStart,
                'label' => $label,
                'count' => count($activeUserSets[$weekStart]),
            ];
        }

        $todayUtc = $nowUtc->startOfDay();
        $fourteenDaysStart = $todayUtc->subDays(13);

        $dailyRows = AttendanceRecord::query()
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->where('attendance_date', '>=', $fourteenDaysStart->toDateString())
            ->where('attendance_date', '<=', $todayUtc->toDateString())
            ->selectRaw('attendance_date, COUNT(*) as aggregate')
            ->groupBy('attendance_date')
            ->pluck('aggregate', 'attendance_date');

        $dailySessions = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = $todayUtc->subDays($i);
            $key = $day->toDateString();
            $dailySessions[] = [
                'date' => $key,
                'label' => $day->format('M j'),
                'count' => (int) ($dailyRows[$key] ?? 0),
            ];
        }

        return [
            'weekly_signups' => $weeklySignups,
            'weekly_active_users' => $weeklyActiveUsers,
            'daily_sessions' => $dailySessions,
        ];
    }
}
