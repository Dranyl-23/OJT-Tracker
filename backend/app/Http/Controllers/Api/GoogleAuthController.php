<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OjtPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly OjtPolicyService $policies,
        private readonly AuditLogService $audit,
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return $this->redirectWithError($request, 'Google sign-in is not configured on this server.');
        }

        $redirectTarget = $this->safeRedirect($request->query('redirect'));
        if ($redirectTarget !== null) {
            $request->session()->put('oauth.intended_redirect', $redirectTarget);
        } else {
            $request->session()->forget('oauth.intended_redirect');
        }

        if ($request->query('mode') === 'link' && Auth::check()) {
            $request->session()->put('oauth.link_user_id', Auth::id());
        } else {
            $request->session()->forget('oauth.link_user_id');
        }

        /** @var GoogleProvider $googleProvider */
        $googleProvider = Socialite::driver('google');

        return $googleProvider
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return $this->redirectWithError($request, 'Google sign-in is not configured on this server.');
        }

        if ($request->filled('error')) {
            $oauthError = Str::lower(trim((string) $request->query('error', '')));
            $message = match (true) {
                in_array($oauthError, ['admin_policy_enforced', 'org_internal'], true) => 'Your school or Google Workspace organization restricts third-party app sign-in. Sign up or sign in with your email and password below instead.',
                $oauthError === 'disallowed_useragent' => 'Google blocked sign-in inside this in-app browser. Open this page in Chrome or Safari and try again.',
                $oauthError === 'access_denied' => 'Google sign-in was canceled. If a school or workspace policy blocked access, register with your email and password below.',
                default => 'Google sign-in was canceled.',
            };

            return $this->redirectWithError($request, $message);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            $inAppBrowser = $this->isInAppBrowser($request->userAgent());
            $sessionCookieName = (string) config('session.cookie');

            Log::warning('Google OAuth state verification failed.', [
                'in_app_browser' => $inAppBrowser,
                'has_session_cookie' => $sessionCookieName !== '' && $request->cookies->has($sessionCookieName),
                'has_request_state' => $request->filled('state'),
                'has_request_code' => $request->filled('code'),
            ]);

            $message = $inAppBrowser
                ? 'Google sign-in cannot be completed inside an in-app browser like Messenger. Tap the menu (•••) to open this page in Chrome or Safari, then try again.'
                : 'Your Google sign-in session expired or browser cookies were blocked. Open this page directly in Chrome or Safari, refresh, and try again.';

            return $this->redirectWithError($request, $message);
        } catch (Throwable $exception) {
            Log::warning('Google OAuth callback failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'in_app_browser' => $this->isInAppBrowser($request->userAgent()),
            ]);

            return $this->redirectWithError($request, 'Google sign-in could not be completed. Please try again in Chrome or Safari, or sign in with email below.');
        }

        $googleId = trim((string) $googleUser->getId());
        $email = Str::lower(trim((string) $googleUser->getEmail()));
        $name = trim((string) ($googleUser->getName() ?: $googleUser->getNickname() ?: 'OJT Intern'));
        $emailVerified = (bool) data_get($googleUser->user ?? [], 'email_verified', false)
            || (bool) data_get($googleUser->user ?? [], 'verified_email', false);

        if ($googleId === '' || $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->redirectWithError($request, 'Google did not return a valid email address for this account.');
        }

        if (! $emailVerified) {
            return $this->redirectWithError($request, 'Your Google account email must be verified before signing in.');
        }

        $linkUserId = $request->session()->pull('oauth.link_user_id');
        $intended = $this->safeRedirect($request->session()->pull('oauth.intended_redirect'));

        if ($linkUserId !== null && Auth::id() === (int) $linkUserId) {
            /** @var User|null $current */
            $current = Auth::user();
            $conflict = User::query()
                ->where('google_id', $googleId)
                ->where('id', '!=', $current?->id)
                ->exists();

            if (! $current || $conflict) {
                return redirect()->away($this->frontendUrl('/profile?oauth_error='.urlencode('That Google account is already linked to another user.')));
            }

            $current->google_id = $googleId;
            if ($current->email_verified_at === null && $current->email === $email) {
                $current->email_verified_at = now();
            }
            $current->save();

            $this->audit->log($current, 'auth.google_linked', $current, null, ['google_email' => $email]);

            return redirect()->away($this->frontendUrl('/profile?google_linked=1'));
        }

        [$user, $eventAction] = DB::transaction(function () use ($googleId, $email, $name): array {
            /** @var User|null $existingByGoogle */
            $existingByGoogle = User::query()->where('google_id', $googleId)->first();
            if ($existingByGoogle) {
                $this->policies->activeFor($existingByGoogle);

                return [$existingByGoogle, 'auth.google_login'];
            }

            /** @var User|null $existingByEmail */
            $existingByEmail = User::query()->where('email', $email)->first();
            if ($existingByEmail) {
                $existingByEmail->google_id = $googleId;
                if ($existingByEmail->email_verified_at === null) {
                    $existingByEmail->email_verified_at = now();
                }
                if (trim($existingByEmail->name) === '') {
                    $existingByEmail->name = Str::limit($name, 120, '');
                }
                $existingByEmail->save();
                $this->policies->activeFor($existingByEmail);

                $this->audit->log($existingByEmail, 'auth.google_linked', $existingByEmail, null, [
                    'email' => $existingByEmail->email,
                ]);

                return [$existingByEmail, 'auth.google_login'];
            }

            $created = new User([
                'name' => Str::limit($name, 120, ''),
                'email' => $email,
            ]);
            $created->google_id = $googleId;
            $created->password = null;
            $created->email_verified_at = now();
            $created->save();

            $this->policies->createInitial($created);
            $this->audit->log($created, 'auth.google_registered', $created, null, [
                'email' => $created->email,
            ]);

            return [$created, 'auth.google_registered'];
        });

        if ($user->isSuspended()) {
            return $this->redirectWithError($request, 'This account has been suspended. Please contact the administrator.');
        }

        $destination = $intended ?? ($user->isAdmin() ? '/admin' : '/dashboard');

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put('two_factor', [
                'user_id' => $user->id,
                'remember' => true,
                'expires_at' => now()->addMinutes(10)->getTimestamp(),
                'redirect' => $destination,
            ]);

            return redirect()->away($this->frontendUrl('/two-factor'));
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        if ($eventAction === 'auth.google_login') {
            $this->audit->log($user, 'auth.google_login', $user);
        }

        return redirect()->away($this->frontendUrl($destination));
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    private function frontendUrl(string $pathAndQuery): string
    {
        $base = rtrim((string) config('app.frontend_url', config('app.url', 'http://localhost:8080')), '/');
        if (! str_starts_with($pathAndQuery, '/')) {
            $pathAndQuery = '/'.$pathAndQuery;
        }

        return $base.$pathAndQuery;
    }

    private function redirectWithError(Request $request, string $message): RedirectResponse
    {
        $isLinking = Auth::check()
            && ($request->query('mode') === 'link'
                || (int) $request->session()->pull('oauth.link_user_id') === (int) Auth::id());

        $path = $isLinking ? '/profile' : '/login';

        return redirect()->away($this->frontendUrl($path.'?oauth_error='.urlencode($message)));
    }

    private function isInAppBrowser(?string $userAgent): bool
    {
        if (! is_string($userAgent) || trim($userAgent) === '') {
            return false;
        }

        return (bool) preg_match(
            '/(?:FBAN|FBAV|FB_IAB|FBIOS|FB4A|Messenger|Orca(?:-Android)?|Instagram|Line\/|MicroMessenger|Musical_ly|BytedanceWebview|TikTok|Snapchat|GSA\/|;\s*wv\))/i',
            $userAgent,
        );
    }

    private function safeRedirect(mixed $candidate): ?string
    {
        if (! is_string($candidate)) {
            return null;
        }

        $trimmed = trim($candidate);
        if ($trimmed === '' || ! str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//')) {
            return null;
        }

        return $trimmed;
    }
}
