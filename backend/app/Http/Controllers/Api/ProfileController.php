<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Requests\Profile\UpdateStudentProfileRequest;
use App\Http\Resources\StudentProfileResource;
use App\Http\Resources\UserResource;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function update(UpdateProfileRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $before = ['name' => $user->name, 'email' => $user->email];

        $user->fill($validated);
        $changed = $user->isDirty();
        $user->save();

        if ($changed) {
            $this->audit->log($user, 'profile.updated', $user, $before, $validated);
        }

        return new UserResource($user->load('studentProfile'));
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->password = $request->validated('password');
        $user->save();

        $this->audit->log($user, 'auth.password_changed', $user);

        return response()->json(['message' => 'Password updated.']);
    }

    public function updateStudentProfile(UpdateStudentProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        /** @var StudentProfile $profile */
        $profile = $user->studentProfile()->firstOrNew(['user_id' => $user->id]);
        $before = $profile->exists ? $profile->only(array_keys($validated)) : null;

        $profile->fill($validated);
        $profile->user_id = $user->id;
        $profile->save();

        $this->audit->log($user, 'profile.student_updated', $profile, $before, $validated);

        return response()->json(['data' => new StudentProfileResource($profile)]);
    }
}
