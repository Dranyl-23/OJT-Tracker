<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DtrVerificationRequestResource;
use App\Models\DtrVerificationRequest;
use App\Models\User;
use App\Services\DtrVerificationService;
use App\Services\OjtTermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DtrVerificationController extends Controller
{
    public function __construct(
        private readonly DtrVerificationService $verifications,
        private readonly OjtTermService $terms,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        return DtrVerificationRequestResource::collection(
            $this->verifications->listForUser($user, $term),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'expected_supervisor_name' => ['nullable', 'string', 'max:120'],
            'expected_supervisor_email' => ['nullable', 'email', 'max:190'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['send_email']) && empty($validated['expected_supervisor_email'])) {
            return response()->json([
                'message' => 'Enter a supervisor email address to send the verification link by email.',
                'errors' => [
                    'expected_supervisor_email' => ['Enter a supervisor email address to send the verification link by email.'],
                ],
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForWrite($user, $request);

        $result = $this->verifications->create($user, $validated, $term);

        return response()->json([
            'data' => (new DtrVerificationRequestResource($result['request']))->resolve(),
            'verification_url' => $result['verification_url'],
            'email_dispatched' => $result['email_dispatched'],
            'message' => $result['email_dispatched']
                ? 'Verification link created and emailed to your supervisor.'
                : 'Verification link created. Copy and share it with your supervisor.',
        ], 201);
    }

    public function revoke(Request $request, DtrVerificationRequest $verification): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($verification->user_id !== $user->id) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        }

        $updated = $this->verifications->revoke($user, $verification);

        return response()->json([
            'data' => (new DtrVerificationRequestResource($updated))->resolve(),
            'message' => 'Verification link revoked.',
        ]);
    }
}
