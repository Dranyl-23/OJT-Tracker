<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogService $audit,
    ) {}

    public function setup(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is already enabled on your account.',
            ], 409);
        }

        $secret = $this->twoFactor->generateSecret();
        $user->two_factor_secret = $secret;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_recovery_codes = null;
        $user->save();

        $qr = $this->twoFactor->qrPayload($user, $secret);

        return response()->json([
            'data' => [
                'secret' => $secret,
                'otpauth_uri' => $qr['otpauth_uri'],
                'qr_data_uri' => $qr['qr_data_uri'],
            ],
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $secret = $user->two_factor_secret;

        if (! is_string($secret) || $secret === '') {
            throw ValidationException::withMessages([
                'code' => ['Start two-factor setup first before confirming a code.'],
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is already active.',
            ], 409);
        }

        if (! $this->twoFactor->verifyCode($user, $secret, (string) $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => ['The 6-digit verification code is incorrect or expired.'],
            ]);
        }

        $recoveryCodes = $this->twoFactor->generateRecoveryCodes();

        $user->two_factor_recovery_codes = $recoveryCodes;
        $user->two_factor_confirmed_at = now();
        $user->save();

        $this->audit->log($user, 'auth.two_factor_enabled', $user);

        return response()->json([
            'data' => new UserResource($user->fresh()->load('studentProfile')),
            'recovery_codes' => $recoveryCodes,
        ]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Enable two-factor authentication before generating recovery codes.',
            ], 409);
        }

        $this->assertOwnerVerified($request, $user);

        $recoveryCodes = $this->twoFactor->generateRecoveryCodes();
        $user->two_factor_recovery_codes = $recoveryCodes;
        $user->save();

        $this->audit->log($user, 'auth.two_factor_recovery_regenerated', $user);

        return response()->json([
            'recovery_codes' => $recoveryCodes,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled() && ! filled($user->two_factor_secret)) {
            return response()->json([
                'data' => new UserResource($user->load('studentProfile')),
            ]);
        }

        $wasConfirmed = $user->hasTwoFactorEnabled();
        if ($wasConfirmed) {
            $this->assertOwnerVerified($request, $user);
        }

        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->save();

        if ($wasConfirmed) {
            $this->audit->log($user, 'auth.two_factor_disabled', $user);
        }

        return response()->json([
            'data' => new UserResource($user->fresh()->load('studentProfile')),
        ]);
    }

    private function assertOwnerVerified(Request $request, User $user): void
    {
        if ($user->hasPassword()) {
            $data = $request->validate([
                'current_password' => ['required', 'string'],
            ]);

            if (! Hash::check((string) $data['current_password'], (string) $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Your current password is incorrect.'],
                ]);
            }

            return;
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $code = (string) $data['code'];
        $valid = $this->twoFactor->verifyCode($user, (string) $user->two_factor_secret, $code)
            || $this->twoFactor->consumeRecoveryCode($user, $code);

        if (! $valid) {
            throw ValidationException::withMessages([
                'code' => ['Enter a valid authenticator or recovery code to proceed.'],
            ]);
        }
    }
}
