<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Terms\SaveTermRequest;
use App\Http\Resources\OjtTermResource;
use App\Models\AttendanceRecord;
use App\Models\OjtTerm;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtPolicyService;
use App\Services\OjtTermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermController extends Controller
{
    public function __construct(
        private readonly OjtTermService $terms,
        private readonly OjtPolicyService $policies,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->terms()->doesntExist()) {
            $this->policies->createInitial($user);
        }

        $items = $user->terms()
            ->orderByRaw('archived_at IS NOT NULL ASC')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get();

        $totalsByTerm = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->where('status', AttendanceRecord::STATUS_COMPLETED)
            ->selectRaw('ojt_term_id, COALESCE(SUM(rendered_minutes), 0) as rendered_minutes, COUNT(*) as sessions_count')
            ->groupBy('ojt_term_id')
            ->get()
            ->keyBy('ojt_term_id');

        $policiesByTerm = $user->policies()
            ->orderByDesc('version')
            ->get()
            ->unique('ojt_term_id')
            ->keyBy('ojt_term_id');

        foreach ($items as $term) {
            $row = $totalsByTerm->get($term->id);
            $policy = $policiesByTerm->get($term->id);
            $logged = (int) ($row->rendered_minutes ?? 0);
            $prior = (int) ($policy?->prior_rendered_minutes ?? 0);
            $term->setAttribute('logged_rendered_minutes', $logged);
            $term->setAttribute('prior_rendered_minutes', $prior);
            $term->setAttribute('rendered_minutes', $logged + $prior);
            $term->setAttribute('sessions_count', (int) ($row->sessions_count ?? 0));
            $term->setAttribute('required_minutes', $policy?->required_minutes);
        }

        $active = $this->terms->activeFor($user);

        return response()->json([
            'data' => OjtTermResource::collection($items)->resolve(),
            'meta' => [
                'active_term_id' => $active?->id,
            ],
        ]);
    }

    public function store(SaveTermRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->createTerm($user, $request->validated(), $this->policies, $this->audit);

        $policy = $this->policies->activeFor($user, $term);
        $prior = (int) ($policy->prior_rendered_minutes ?? 0);
        $term->setAttribute('logged_rendered_minutes', 0);
        $term->setAttribute('prior_rendered_minutes', $prior);
        $term->setAttribute('rendered_minutes', $prior);
        $term->setAttribute('sessions_count', 0);
        $term->setAttribute('required_minutes', $policy->required_minutes);

        return response()->json(['data' => new OjtTermResource($term)], 201);
    }

    public function update(SaveTermRequest $request, OjtTerm $term): JsonResponse
    {
        $this->authorize('update', $term);

        $validated = $request->validated();
        $before = [
            'name' => $term->name,
            'code' => $term->code,
            'company' => $term->company,
            'supervisor_name' => $term->supervisor_name,
        ];

        $term->fill([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'company' => $validated['company'] ?? null,
            'supervisor_name' => $validated['supervisor_name'] ?? null,
        ]);

        if ($term->isDirty()) {
            $term->save();
            $this->audit->log($request->user(), 'term.updated', $term, $before, [
                'name' => $term->name,
                'code' => $term->code,
                'company' => $term->company,
                'supervisor_name' => $term->supervisor_name,
            ]);
        }

        return response()->json(['data' => new OjtTermResource($term->fresh())]);
    }

    public function activate(Request $request, OjtTerm $term): JsonResponse
    {
        $this->authorize('update', $term);

        $activated = $this->terms->activate($request->user(), $term, $this->audit);

        return response()->json(['data' => new OjtTermResource($activated)]);
    }

    public function archive(Request $request, OjtTerm $term): JsonResponse
    {
        $this->authorize('update', $term);

        $archived = $this->terms->archive($request->user(), $term, $this->audit);

        return response()->json(['data' => new OjtTermResource($archived)]);
    }

    public function reopen(Request $request, OjtTerm $term): JsonResponse
    {
        $this->authorize('update', $term);

        $reopened = $this->terms->reopen($request->user(), $term, $this->audit);

        return response()->json(['data' => new OjtTermResource($reopened)]);
    }
}
