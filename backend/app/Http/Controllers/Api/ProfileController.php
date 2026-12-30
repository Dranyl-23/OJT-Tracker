<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\DeleteAccountRequest;
use App\Http\Requests\Profile\UpdateAvatarRequest;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Requests\Profile\UpdateReminderPreferencesRequest;
use App\Http\Requests\Profile\UpdateStudentProfileRequest;
use App\Http\Resources\StudentProfileResource;
use App\Http\Resources\UserResource;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\UserReview;
use App\Services\AccountDataService;
use App\Services\AuditLogService;
use App\Services\AvatarImageService;
use App\Services\UserReviewService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController extends Controller
{
    /** @var array<int, array{ext: string, mime: string}> */
    private const IMAGE_TYPE_META = [
        IMAGETYPE_JPEG => ['ext' => 'jpg', 'mime' => 'image/jpeg'],
        IMAGETYPE_PNG => ['ext' => 'png', 'mime' => 'image/png'],
        IMAGETYPE_WEBP => ['ext' => 'webp', 'mime' => 'image/webp'],
    ];

    /** @var array<string, string> */
    private const EXTENSION_MIMES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly AvatarImageService $avatarImages,
        private readonly AccountDataService $accountData,
        private readonly UserReviewService $reviews,
    ) {}

    public function update(UpdateProfileRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $before = ['name' => $user->name, 'email' => $user->email];

        $user->fill($validated);
        $emailChanged = $user->isDirty('email');
        $changed = $user->isDirty();

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($changed) {
            $this->audit->log($user, 'profile.updated', $user, $before, $validated);
        }

        if ($emailChanged && config('auth.require_email_verification', false)) {
            $user->sendEmailVerificationNotification();
            $this->audit->log($user, 'auth.verification_sent', $user);
        }

        return new UserResource($user->load('studentProfile'));
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $hadPassword = $user->hasPassword();
        $user->password = $request->validated('password');
        $user->save();

        $this->audit->log($user, $hadPassword ? 'auth.password_changed' : 'auth.password_set', $user);

        return response()->json([
            'message' => $hadPassword ? 'Password updated.' : 'Local password saved. You can now sign in with email or Google.',
            'data' => new UserResource($user->fresh()->load('studentProfile')),
        ]);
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

    public function updateReminders(UpdateReminderPreferencesRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $before = [
            'open_session_reminder_enabled' => (bool) $user->open_session_reminder_enabled,
            'open_session_reminder_minutes' => (int) ($user->open_session_reminder_minutes ?? 30),
        ];

        $user->open_session_reminder_enabled = (bool) $validated['open_session_reminder_enabled'];
        $user->open_session_reminder_minutes = (int) $validated['open_session_reminder_minutes'];

        if ($user->isDirty()) {
            $user->save();
            $this->audit->log($user, 'profile.reminders_updated', $user, $before, [
                'open_session_reminder_enabled' => $user->open_session_reminder_enabled,
                'open_session_reminder_minutes' => $user->open_session_reminder_minutes,
            ]);
        }

        return new UserResource($user->load('studentProfile'));
    }

    public function completeOnboarding(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasCompletedOnboarding()) {
            $user->forceFill(['onboarding_completed_at' => now()])->save();
            $this->audit->log($user, 'profile.onboarding_completed', $user);
        }

        return new UserResource($user->load('studentProfile'));
    }

    public function showAvatar(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $path = $user->avatar_path;

        abort_if(! is_string($path) || ! str_starts_with($path, "avatars/{$user->id}/"), 404, 'Profile photo not found.');

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->avatarDisk());
        abort_if(! $disk->exists($path), 404, 'Profile photo not found.');

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeType = self::EXTENSION_MIMES[$extension] ?? null;
        abort_if($mimeType === null, 404, 'Profile photo not found.');

        $cacheControl = $request->filled('v')
            ? 'private, max-age=604800, immutable'
            : 'private, no-cache';

        return $disk->response($path, null, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $cacheControl,
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'none'; script-src 'none'",
        ]);
    }

    public function updateAvatar(UpdateAvatarRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $file = $request->file('avatar');
        $realPath = $file?->getRealPath();
        $imageInfo = is_string($realPath) && $realPath !== '' ? @getimagesize($realPath) : false;
        $imageType = is_array($imageInfo) ? (int) ($imageInfo[2] ?? 0) : 0;
        $typeMeta = self::IMAGE_TYPE_META[$imageType] ?? null;

        abort_if($typeMeta === null || $file === null, 422, 'Unsupported image format.');

        $disk = Storage::disk($this->avatarDisk());
        $filename = Str::uuid()->toString().'.'.$typeMeta['ext'];
        $targetPath = "avatars/{$user->id}/{$filename}";

        $optimized = $this->avatarImages->optimize(
            $file,
            $imageType,
            (int) ($imageInfo[0] ?? 0),
            (int) ($imageInfo[1] ?? 0),
        );

        if ($optimized !== null) {
            $stored = $disk->put($targetPath, $optimized['contents']);
            abort_if(! $stored, 500, 'Could not store profile photo.');
            $newPath = $targetPath;
            $bytes = $optimized['bytes'];
        } else {
            $newPath = $disk->putFileAs("avatars/{$user->id}", $file, $filename);
            abort_if(! is_string($newPath) || $newPath === '', 500, 'Could not store profile photo.');
            $bytes = $file->getSize() ?: 0;
        }

        $oldPath = $user->avatar_path;

        try {
            DB::transaction(function () use ($user, $newPath, $oldPath, $typeMeta, $bytes, $optimized): void {
                $user->avatar_path = $newPath;
                $user->avatar_updated_at = now();
                $user->save();

                $this->audit->log(
                    $user,
                    'profile.avatar_updated',
                    $user,
                    ['has_avatar' => $oldPath !== null],
                    [
                        'has_avatar' => true,
                        'mime_type' => $typeMeta['mime'],
                        'bytes' => $bytes,
                        'optimized' => $optimized !== null,
                    ],
                );
            });
        } catch (Throwable $exception) {
            $disk->delete($newPath);
            throw $exception;
        }

        if ($oldPath && $oldPath !== $newPath) {
            $disk->delete($oldPath);
        }

        $this->flushPublicReviewsIfApproved($user);

        return new UserResource($user->load('studentProfile'));
    }

    public function destroyAvatar(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $oldPath = $user->avatar_path;

        if ($oldPath !== null) {
            DB::transaction(function () use ($user): void {
                $user->avatar_path = null;
                $user->avatar_updated_at = null;
                $user->save();

                $this->audit->log(
                    $user,
                    'profile.avatar_removed',
                    $user,
                    ['has_avatar' => true],
                    ['has_avatar' => false],
                );
            });

            Storage::disk($this->avatarDisk())->delete($oldPath);

            $this->flushPublicReviewsIfApproved($user);
        }

        return new UserResource($user->load('studentProfile'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $archive = $this->accountData->createArchive($user);

        $this->audit->log($user, 'profile.data_exported', $user, null, $archive['counts']);

        return response()->download($archive['path'], $archive['filename'], [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->accountData->deleteAccount($user);

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Your account and all associated OJT records have been permanently deleted.',
        ]);
    }

    private function flushPublicReviewsIfApproved(User $user): void
    {
        $hasPublicReview = $user->review()
            ->where('status', UserReview::STATUS_APPROVED)
            ->where('show_avatar', true)
            ->exists();

        if ($hasPublicReview) {
            $this->reviews->forgetPublicCache();
        }
    }

    private function avatarDisk(): string
    {
        return (string) config('filesystems.avatar_disk', 'local');
    }
}
