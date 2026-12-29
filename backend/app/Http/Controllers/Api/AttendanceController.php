<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\TimeOutRequest;
use App\Http\Requests\Attendance\UpdateRemarksRequest;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\CorrectionResource;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\AuditLogService;
use App\Services\OjtTermService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AuditLogService $audit,
        private readonly OjtTermService $terms,
    ) {}

    public function active(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);
        $record = $this->attendance->openSessionFor($user, $term);

        return response()->json([
            'data' => $record ? (new AttendanceResource($record))->resolve() : null,
        ]);
    }

    public function timeIn(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForWrite($user, $request);
        $record = $this->attendance->timeIn($user, $term);

        return response()->json(['data' => new AttendanceResource($record)], 201);
    }

    public function timeOut(TimeOutRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $request->filled('term_id') || $request->headers->has('X-OJT-Term')
            ? $this->terms->resolveForWrite($user, $request)
            : null;
        $result = $this->attendance->timeOutWithActivity($user, $term, $request->validated());

        return response()->json([
            'data' => new AttendanceResource($result['record']),
            'activity' => $result['activity'] ? (new ActivityLogResource($result['activity']))->resolve() : null,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'in:open,completed'],
            'flag' => ['nullable', 'string', 'in:late,self_corrected,verified,unverified'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        $query = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->with(['breaks', 'policy', 'verificationRequest'])
            ->orderByDesc('attendance_date')
            ->orderByDesc('time_in_at');

        if (! empty($filters['from'])) {
            $query->where('attendance_date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->where('attendance_date', '<=', $filters['to']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['flag'])) {
            match ($filters['flag']) {
                'late' => $query->where('is_late', true),
                'self_corrected' => $query->where('is_self_corrected', true),
                'verified' => $query->where('verification_status', 'verified'),
                'unverified' => $query->where('verification_status', 'unverified'),
                default => null,
            };
        }

        if (isset($filters['q']) && trim((string) $filters['q']) !== '') {
            $like = SqlLike::contains((string) $filters['q']);
            $escape = SqlLike::ESCAPE_CHAR;
            $query->where(function ($inner) use ($like, $escape): void {
                $inner->whereRaw("remarks LIKE ? ESCAPE '{$escape}'", [$like])
                    ->orWhereRaw("attendance_date LIKE ? ESCAPE '{$escape}'", [$like]);
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 10);

        return AttendanceResource::collection($query->paginate($perPage)->withQueryString());
    }

    public function show(Request $request, AttendanceRecord $attendance): JsonResponse
    {
        $this->authorize('view', $attendance);

        $attendance->load(['breaks', 'policy', 'corrections.reviewer', 'verificationRequest']);

        $audits = AuditLog::query()
            ->where('user_id', $request->user()->id)
            ->where('auditable_type', AttendanceRecord::class)
            ->where('auditable_id', $attendance->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => (new AttendanceResource($attendance))->resolve(),
            'meta' => [
                'corrections' => CorrectionResource::collection($attendance->corrections)->resolve(),
                'audit_logs' => AuditLogResource::collection($audits)->resolve(),
            ],
        ]);
    }

    public function updateRemarks(UpdateRemarksRequest $request, AttendanceRecord $attendance): JsonResponse
    {
        $this->authorize('update', $attendance);

        if ($attendance->ojt_term_id) {
            $this->terms->ensureWritable($attendance->term);
        }

        $before = ['remarks' => $attendance->remarks];
        $attendance->update(['remarks' => $request->validated('remarks')]);

        $this->audit->log($request->user(), 'attendance.remarks_updated', $attendance, $before, [
            'remarks' => $attendance->remarks,
        ]);

        $attendance->load(['breaks', 'policy']);

        return response()->json(['data' => new AttendanceResource($attendance)]);
    }

    public function startBreak(Request $request, AttendanceRecord $attendance): JsonResponse
    {
        $this->authorize('update', $attendance);

        /** @var User $user */
        $user = $request->user();
        $this->attendance->startBreak($user, $attendance);

        $record = $attendance->fresh()->load(['breaks', 'policy']);

        return response()->json(['data' => new AttendanceResource($record)], 201);
    }

    public function endBreak(Request $request, AttendanceBreak $break): JsonResponse
    {
        $this->authorize('update', $break);

        /** @var User $user */
        $user = $request->user();
        $this->attendance->endBreak($user, $break);

        $record = AttendanceRecord::query()->findOrFail($break->attendance_record_id)->load(['breaks', 'policy']);

        return response()->json(['data' => new AttendanceResource($record)]);
    }
}
