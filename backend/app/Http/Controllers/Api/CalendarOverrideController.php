<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Calendar\SaveCalendarOverrideRequest;
use App\Http\Resources\CalendarOverrideResource;
use App\Models\CalendarOverride;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtTermService;
use App\Services\ProgressCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CalendarOverrideController extends Controller
{
    public function __construct(
        private readonly OjtTermService $terms,
        private readonly AuditLogService $audit,
        private readonly ProgressCacheService $progressCache,
    ) {}

    public function upsert(SaveCalendarOverrideRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForWrite($user, $request);
        $validated = $request->validated();

        $existing = CalendarOverride::query()
            ->where('ojt_term_id', $term->id)
            ->whereDate('override_date', $validated['override_date'])
            ->first();

        $before = $existing ? [
            'override_date' => $existing->override_date?->format('Y-m-d'),
            'type' => $existing->type,
            'label' => $existing->label,
            'notes' => $existing->notes,
        ] : null;

        $override = $existing ?? new CalendarOverride([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'override_date' => $validated['override_date'],
        ]);

        $override->fill([
            'type' => $validated['type'],
            'label' => trim($validated['label']),
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                ? trim((string) $validated['notes'])
                : null,
        ]);
        $override->save();
        $this->progressCache->forget($user->id, $term->id);

        $this->audit->log($user, 'calendar.override_saved', $override, $before, [
            'override_date' => $override->override_date?->format('Y-m-d'),
            'type' => $override->type,
            'label' => $override->label,
            'notes' => $override->notes,
        ]);

        return response()->json(['data' => new CalendarOverrideResource($override)], $existing ? 200 : 201);
    }

    public function destroy(Request $request, CalendarOverride $override): Response
    {
        $this->authorize('delete', $override);
        $this->terms->ensureWritable($override->term);

        $before = [
            'override_date' => $override->override_date?->format('Y-m-d'),
            'type' => $override->type,
            'label' => $override->label,
        ];

        $userId = (int) $override->user_id;
        $termId = $override->ojt_term_id;

        $this->audit->log($request->user(), 'calendar.override_deleted', $override, $before);
        $override->delete();
        $this->progressCache->forget($userId, $termId);

        return response()->noContent();
    }
}
