<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\SaveActivityRequest;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtTermService;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ActivityLogController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly OjtTermService $terms,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        $query = ActivityLog::query()
            ->where('user_id', $user->id)
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->orderByDesc('log_date')
            ->orderByDesc('id');

        if (! empty($filters['from'])) {
            $query->where('log_date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->where('log_date', '<=', $filters['to']);
        }

        if (isset($filters['q']) && trim((string) $filters['q']) !== '') {
            $like = SqlLike::contains((string) $filters['q']);
            $escape = SqlLike::ESCAPE_CHAR;
            $query->where(function ($inner) use ($like, $escape): void {
                $inner->whereRaw("title LIKE ? ESCAPE '{$escape}'", [$like])
                    ->orWhereRaw("description LIKE ? ESCAPE '{$escape}'", [$like])
                    ->orWhereRaw("log_date LIKE ? ESCAPE '{$escape}'", [$like]);
            });
        }

        return ActivityLogResource::collection(
            $query->paginate((int) ($filters['per_page'] ?? 10))->withQueryString(),
        );
    }

    public function store(SaveActivityRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForWrite($user, $request);

        $activity = $user->activityLogs()->create(array_merge(
            $request->validated(),
            ['ojt_term_id' => $term->id],
        ));

        $this->audit->log($user, 'activity.created', $activity, null, $this->auditSnapshot($activity));

        return response()->json(['data' => new ActivityLogResource($activity)], 201);
    }

    public function update(SaveActivityRequest $request, ActivityLog $activity): JsonResponse
    {
        $this->authorize('update', $activity);
        if ($activity->ojt_term_id) {
            $this->terms->ensureWritable($activity->term);
        }

        $before = $this->auditSnapshot($activity);
        $activity->update($request->validated());

        $this->audit->log($request->user(), 'activity.updated', $activity, $before, $this->auditSnapshot($activity));

        return response()->json(['data' => new ActivityLogResource($activity)]);
    }

    public function destroy(Request $request, ActivityLog $activity): Response
    {
        $this->authorize('delete', $activity);
        if ($activity->ojt_term_id) {
            $this->terms->ensureWritable($activity->term);
        }

        $before = $this->auditSnapshot($activity);
        $this->audit->log($request->user(), 'activity.deleted', $activity, $before);
        $activity->delete();

        return response()->noContent();
    }

    /**
     * Stable, human-readable snapshot for audit trails (date-only field kept as Y-m-d).
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(ActivityLog $activity): array
    {
        return [
            'log_date' => $activity->log_date?->toDateString(),
            'title' => $activity->title,
            'description' => $activity->description,
            'duration_minutes' => $activity->duration_minutes,
            'attendance_record_id' => $activity->attendance_record_id,
        ];
    }
}
