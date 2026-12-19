<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Resources\OjtPolicyResource;
use App\Http\Resources\OjtTermResource;
use App\Models\OjtTerm;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtPolicyService;
use App\Services\OjtTermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly OjtTermService $terms,
        private readonly AuditLogService $audit,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        return response()->json(['data' => $this->data($user, $term)]);
    }

    public function history(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        $history = $user->policies()
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->orderByDesc('version')
            ->get();

        return response()->json([
            'data' => OjtPolicyResource::collection($history)->resolve(),
        ]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForWrite($user, $request);

        $previous = $this->policies->activeFor($user, $term);
        $previousSnapshot = $this->policies->snapshot($previous);

        $result = $this->policies->saveVersion($user, $request->validated(), $term);
        $policy = $result['policy'];

        if ($result['created']) {
            $this->audit->log(
                $user,
                'settings.policy_version_created',
                $policy,
                $previousSnapshot,
                $this->policies->snapshot($policy),
            );
        }

        return response()->json([
            'data' => $this->data($user, $term),
            'meta' => [
                'created' => $result['created'],
                'message' => $result['created']
                    ? 'Saved as policy version v'.$policy->version.'. Existing attendance records keep the policy they were recorded under.'
                    : 'No changes detected; the active policy version was kept.',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(User $user, ?OjtTerm $term = null): array
    {
        $active = $this->policies->activeFor($user, $term);
        $history = $user->policies()
            ->when($term, fn ($q) => $q->where('ojt_term_id', $term->id))
            ->orderByDesc('version')
            ->get();

        return [
            'term' => $term ? (new OjtTermResource($term))->resolve() : null,
            'active' => (new OjtPolicyResource($active))->resolve(),
            'history' => OjtPolicyResource::collection($history)->resolve(),
        ];
    }
}
