<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $users,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['all', User::ROLE_STUDENT, User::ROLE_ADMIN])],
            'status' => ['nullable', Rule::in(['all', 'active', 'suspended', 'unverified'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        $paginator = $this->users->paginateDirectory($validated);

        return AdminUserResource::collection($paginator)->additional([
            'meta' => [
                'counts' => $this->users->userCounts(),
            ],
        ]);
    }

    public function verifyEmail(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->users->verifyEmail($user, $actor);

        return response()->json([
            'data' => (new AdminUserResource($updated))->resolve($request),
            'meta' => ['counts' => $this->users->userCounts()],
            'message' => "{$updated->email} has been marked as verified.",
        ]);
    }

    public function resendVerification(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->users->resendVerification($user, $actor);

        return response()->json([
            'data' => (new AdminUserResource($updated))->resolve($request),
            'meta' => ['counts' => $this->users->userCounts()],
            'message' => "Verification link sent to {$updated->email}.",
        ]);
    }

    public function resetTwoFactor(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->users->resetTwoFactor($user, $actor);

        return response()->json([
            'data' => (new AdminUserResource($updated))->resolve($request),
            'meta' => ['counts' => $this->users->userCounts()],
            'message' => "Two-factor authentication has been reset for {$updated->email}.",
        ]);
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->users->suspend($user, $actor, $validated['reason'] ?? null);

        return response()->json([
            'data' => (new AdminUserResource($updated))->resolve($request),
            'meta' => ['counts' => $this->users->userCounts()],
            'message' => "{$updated->email} has been suspended and signed out.",
        ]);
    }

    public function reactivate(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->users->reactivate($user, $actor);

        return response()->json([
            'data' => (new AdminUserResource($updated))->resolve($request),
            'meta' => ['counts' => $this->users->userCounts()],
            'message' => "{$updated->email} has been reactivated.",
        ]);
    }

    public function updateRole(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_ADMIN])],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->users->updateRole($user, $validated['role'], $actor);

        $note = $validated['role'] === User::ROLE_STUDENT && $updated->isEnvAdmin()
            ? ' Note: this email is still listed in ADMIN_EMAILS on the server.'
            : '';

        return response()->json([
            'data' => (new AdminUserResource($updated))->resolve($request),
            'meta' => ['counts' => $this->users->userCounts()],
            'message' => ($validated['role'] === User::ROLE_ADMIN
                ? "{$updated->email} has been promoted to Admin."
                : "{$updated->email} has been changed to Student.").$note,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $email = $user->email;
        $this->users->deleteUser($user, $actor);

        return response()->json([
            'message' => "Account {$email} and all associated records have been permanently deleted.",
            'meta' => ['counts' => $this->users->userCounts()],
        ]);
    }
}
