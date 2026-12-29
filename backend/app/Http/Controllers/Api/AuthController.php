<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtPolicyService;
use App\Services\TwoFactorService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly AuditLogService $audit,
        private readonly TwoFactorService $twoFactor,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create($request->only('name', 'email', 'password'));
            $this->policies->createInitial($user);
            $this->audit->log($user, 'auth.registered', $user, null, ['email' => $user->email]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        if (config('auth.require_email_verification', false)) {
            $user->sendEmailVerificationNotification();
            $this->audit->log($user, 'auth.verification_sent', $user);
        }

        return response()->json([
            'data' => new UserResource($user->load('studentProfile')),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $request->validateCredentials();

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => ['This account has been suspended. Please contact the administrator.'],
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put('two_factor', [
                'user_id' => $user->id,
                'remember' => $request->boolean('remember'),
                'expires_at' => now()->addMinutes(10)->getTimestamp(),
                'redirect' => null,
            ]);

            return response()->json([
                'two_factor' => true,
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $this->audit->log($user, 'auth.login', $user);

        return response()->json([
            'data' => new UserResource($user->load('studentProfile')),
        ]);
    }

    public function twoFactorChallenge(TwoFactorChallengeRequest $request): JsonResponse
    {
        $pending = $request->session()->get('two_factor');

        if (! is_array($pending) || empty($pending['user_id']) || (int) ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget('two_factor');

            throw ValidationException::withMessages([
                'code' => ['Your verification session expired. Please sign in again.'],
            ]);
        }

        /** @var User|null $user */
        $user = User::query()->find((int) $pending['user_id']);
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget('two_factor');

            throw ValidationException::withMessages([
                'code' => ['Your verification session is no longer valid. Please sign in again.'],
            ]);
        }

        if ($user->isSuspended()) {
            $request->session()->forget('two_factor');

            throw ValidationException::withMessages([
                'code' => ['This account has been suspended. Please contact the administrator.'],
            ]);
        }

        $throttleKey = '2fa_challenge:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'code' => ["Too many failed verification attempts. Try again in {$seconds} seconds."],
            ]);
        }

        $code = $request->validated('code');
        $recoveryCode = $request->validated('recovery_code');

        $verifiedBy = null;
        if (is_string($code) && trim($code) !== '') {
            if ($this->twoFactor->verifyCode($user, (string) $user->two_factor_secret, $code)) {
                $verifiedBy = 'totp';
            }
        } elseif (is_string($recoveryCode) && trim($recoveryCode) !== '') {
            if ($this->twoFactor->consumeRecoveryCode($user, $recoveryCode)) {
                $verifiedBy = 'recovery_code';
            }
        }

        if ($verifiedBy === null) {
            RateLimiter::hit($throttleKey, 60);

            $errorField = is_string($recoveryCode) && trim($recoveryCode) !== '' ? 'recovery_code' : 'code';

            throw ValidationException::withMessages([
                $errorField => [$errorField === 'recovery_code' ? 'Invalid or already used recovery code.' : 'Invalid authenticator code.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        $remember = (bool) ($pending['remember'] ?? false);
        $redirect = is_string($pending['redirect'] ?? null) ? $pending['redirect'] : null;

        $request->session()->forget('two_factor');
        Auth::login($user, $remember);
        $request->session()->regenerate();

        $this->audit->log($user, 'auth.login', $user, null, [
            'two_factor' => true,
            'method' => $verifiedBy,
        ]);

        return response()->json([
            'data' => new UserResource($user->fresh()->load('studentProfile')),
            'redirect' => $redirect,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user) {
            $this->audit->log($user, 'auth.logout', $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load('studentProfile')),
        ]);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $status = Password::sendResetLink(['email' => $email]);

        if ($status === Password::RESET_LINK_SENT) {
            $user = User::where('email', $email)->first();
            if ($user) {
                $this->audit->log($user, 'auth.password_reset_requested', $user);
            }
        }

        return response()->json([
            'message' => 'If an account exists for that email address, we have sent a password reset link.',
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))
                        ->where('user_id', $user->id)
                        ->delete();
                }

                event(new PasswordReset($user));
                $this->audit->log($user, 'auth.password_reset', $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'message' => 'Your password has been reset. You can sign in now.',
        ]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email address is already verified.']);
        }

        $user->sendEmailVerificationNotification();
        $this->audit->log($user, 'auth.verification_sent', $user);

        return response()->json([
            'message' => 'Verification link sent. Please check your inbox.',
        ]);
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        abort_unless(
            hash_equals(sha1($user->getEmailForVerification()), $hash),
            403,
            'Invalid verification link.',
        );

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            $this->audit->log($user, 'auth.email_verified', $user);
        }

        return response()->json([
            'message' => 'Your email address has been verified.',
            'verified' => true,
        ]);
    }
}
