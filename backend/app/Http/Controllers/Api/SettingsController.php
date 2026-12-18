<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Resources\OjtPolicyResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly AuditLogService $audit,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->data($request->user())]);
    }

    public function history(Request $request): JsonResponse
    {
        $history = $request->user()->policies()->orderByDesc('version')->get();

        return response()->json([
            'data' => OjtPolicyResource::collection($history)->resolve(),
        ]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $previous = $this->policies->activeFor($user);
        $previousSnapshot = $this->policies->snapshot($previous);

        $result = $this->policies->saveVersion($user, $request->validated());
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
            'data' => $this->data($user),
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
    private function data(User $user): array
    {
        $active = $this->policies->activeFor($user);
        $history = $user->policies()->orderByDesc('version')->get();

        return [
            'active' => (new OjtPolicyResource($active))->resolve(),
            'history' => OjtPolicyResource::collection($history)->resolve(),
        ];
    }
}
