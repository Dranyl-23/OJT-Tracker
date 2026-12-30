<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\OjtPolicyResource;
use App\Http\Resources\OjtTermResource;
use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\OjtPolicy;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\DutyHoursCalculatorService;
use App\Services\OjtAnalyticsService;
use App\Services\OjtProgressService;
use App\Services\OjtTermService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly OjtProgressService $progress,
        private readonly AttendanceService $attendance,
        private readonly DutyHoursCalculatorService $calculator,
        private readonly OjtTermService $terms,
        private readonly OjtAnalyticsService $analytics,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        $summary = $this->progress->summary($user, $term);
        /** @var OjtPolicy $policy */
        $policy = $summary['policy'];

        $timezone = $this->calculator->timezone($policy);
        $today = CarbonImmutable::now('UTC')->setTimezone($timezone)->toDateString();

        $todayRecord = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->where('attendance_date', $today)
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->selectRaw('COALESCE(SUM(rendered_minutes), 0) as rendered_minutes, COUNT(*) as sessions')
            ->first();

        $active = $this->attendance->openSessionFor($user, $term);

        $recentRecords = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->with(['breaks', 'policy'])
            ->orderByDesc('attendance_date')
            ->orderByDesc('time_in_at')
            ->limit(5)
            ->get();

        $recentActivities = ActivityLog::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return response()->json([
            'data' => [
                'term' => $term ? (new OjtTermResource($term))->resolve() : null,
                'policy' => (new OjtPolicyResource($policy))->resolve(),
                'active_session' => $active ? (new AttendanceResource($active))->resolve() : null,
                'progress' => [
                    'required_minutes' => $summary['required_minutes'],
                    'prior_rendered_minutes' => $summary['prior_rendered_minutes'],
                    'logged_rendered_minutes' => $summary['logged_rendered_minutes'],
                    'rendered_minutes' => $summary['rendered_minutes'],
                    'remaining_minutes' => $summary['remaining_minutes'],
                    'excess_minutes' => $summary['excess_minutes'],
                    'progress_percent' => $summary['progress_percent'],
                    'regular_minutes' => $summary['regular_minutes'],
                    'overtime_minutes' => $summary['overtime_minutes'],
                    'gross_minutes' => $summary['gross_minutes'],
                    'break_minutes' => $summary['break_minutes'],
                    'net_minutes' => $summary['net_minutes'],
                    'sessions' => $summary['sessions'],
                    'late_sessions' => $summary['late_sessions'],
                    'self_corrected_sessions' => $summary['self_corrected_sessions'],
                ],
                'estimate' => $summary['estimate'],
                'analytics' => $this->analytics->forDashboard($user, $term, $policy),
                'today' => [
                    'date' => $today,
                    'rendered_minutes' => (int) $todayRecord->rendered_minutes,
                    'sessions' => (int) $todayRecord->sessions,
                ],
                'recent_records' => AttendanceResource::collection($recentRecords)->resolve(),
                'recent_activities' => ActivityLogResource::collection($recentActivities)->resolve(),
                'has_review' => $user->review()->exists(),
            ],
        ]);
    }
}
