<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DtrVerificationService;
use App\Services\TurnstileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicDtrVerificationController extends Controller
{
    public function __construct(
        private readonly DtrVerificationService $verifications,
        private readonly TurnstileService $turnstile,
    ) {}

    public function show(string $token): JsonResponse
    {
        $payload = $this->verifications->inspectPublic($token);
        if ($payload === null) {
            return response()->json([
                'message' => 'This verification link is invalid or could not be found.',
            ], 404);
        }

        return response()->json(['data' => $payload]);
    }

    public function decide(Request $request, string $token): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reviewer_name' => ['required', 'string', 'min:2', 'max:120'],
            'reviewer_title' => ['required', 'string', 'min:2', 'max:120'],
            'reviewer_email' => ['nullable', 'email', 'max:190'],
            'reviewer_remarks' => [
                Rule::requiredIf(fn (): bool => $request->input('decision') === 'reject'),
                'nullable',
                'string',
                'max:1000',
            ],
            'attested' => ['required', 'accepted'],
            'turnstile_token' => ['nullable', 'string', 'max:4096'],
        ], [
            'attested.accepted' => 'Please confirm that you have reviewed these duty records before signing off.',
            'reviewer_remarks.required' => 'Please include remarks explaining what needs to be revised when returning a DTR.',
        ]);

        if ($this->turnstile->isEnabled()) {
            $this->turnstile->verify(
                $request->input('turnstile_token') ?? $request->input('cf-turnstile-response'),
                $request->ip(),
                'verify_dtr',
                $request->getHost(),
            );
        }

        $payload = $this->verifications->submitDecision(
            $token,
            $validated,
            $request->ip(),
            $request->userAgent(),
        );

        if ($payload === null) {
            return response()->json([
                'message' => 'This verification link is invalid or could not be found.',
            ], 404);
        }

        return response()->json([
            'data' => $payload,
            'message' => $validated['decision'] === 'approve'
                ? 'DTR verified and signed off successfully.'
                : 'DTR returned to the intern with your remarks.',
        ]);
    }
}
