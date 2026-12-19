<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ReviewCorrectionRequest;
use App\Http\Requests\Attendance\StoreCorrectionRequest;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\CorrectionResource;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceCorrectionService;
use App\Services\OjtTermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CorrectionController extends Controller
{
    public function __construct(
        private readonly AttendanceCorrectionService $corrections,
        private readonly OjtTermService $terms,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        $corrections = AttendanceCorrection::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->whereHas(
                'attendanceRecord',
                fn ($inner) => $inner->where('ojt_term_id', $term->id),
            ))
            ->with(['reviewer', 'attendanceRecord'])
            ->orderByDesc('id')
            ->paginate(10);

        return CorrectionResource::collection($corrections);
    }

    public function store(StoreCorrectionRequest $request, AttendanceRecord $attendance): JsonResponse
    {
        $this->authorize('update', $attendance);

        /** @var User $user */
        $user = $request->user();
        $correction = $this->corrections->requestCorrection($user, $attendance, $request->validated());

        return response()->json(['data' => new CorrectionResource($correction)], 201);
    }

    public function apply(ReviewCorrectionRequest $request, AttendanceCorrection $correction): JsonResponse
    {
        $this->authorize('update', $correction);

        /** @var User $user */
        $user = $request->user();
        $record = $this->corrections->apply($user, $correction, $request->validated('review_notes'));
        $record->load(['breaks', 'policy']);

        return response()->json(['data' => new AttendanceResource($record)]);
    }

    public function reject(ReviewCorrectionRequest $request, AttendanceCorrection $correction): JsonResponse
    {
        $this->authorize('update', $correction);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->corrections->reject($user, $correction, $request->validated('review_notes'));
        $updated->load('reviewer');

        return response()->json(['data' => new CorrectionResource($updated)]);
    }
}
