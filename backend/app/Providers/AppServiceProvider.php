<?php

namespace App\Providers;

use App\Support\AuthMailBuilder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureTrustedProxies();
        $this->configureSpaAuthLinks();
    }

    private function configureSpaAuthLinks(): void
    {
        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return AuthMailBuilder::resetPasswordUrl($notifiable, $token);
        });

        VerifyEmail::createUrlUsing(function (object $notifiable): string {
            $expireMinutes = max(5, (int) config('auth.verification.expire', 60));
            $id = method_exists($notifiable, 'getKey') ? $notifiable->getKey() : null;
            $hash = method_exists($notifiable, 'getEmailForVerification')
                ? sha1($notifiable->getEmailForVerification())
                : '';

            $signedPath = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes($expireMinutes),
                ['id' => $id, 'hash' => $hash],
                absolute: false,
            );

            parse_str((string) parse_url($signedPath, PHP_URL_QUERY), $query);

            $frontend = rtrim((string) config('app.frontend_url'), '/');

            return $frontend.'/verify-email?'.http_build_query([
                'id' => $id,
                'hash' => $hash,
                'expires' => $query['expires'] ?? null,
                'signature' => $query['signature'] ?? null,
            ]);
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            return AuthMailBuilder::resetPassword($notifiable, AuthMailBuilder::resetPasswordUrl($notifiable, $token));
        });

        VerifyEmail::toMailUsing(function (object $notifiable, string $url): MailMessage {
            return AuthMailBuilder::verifyEmail($notifiable, $url);
        });
    }

    /**
     * Honour TRUSTED_PROXIES (see config/trustedproxy.php) so audit logs record
     * the real client IP and HTTPS is detected behind a reverse proxy.
     */
    private function configureTrustedProxies(): void
    {
        $configured = config('trustedproxy.proxies');

        if (is_string($configured)) {
            $configured = array_values(array_filter(array_map('trim', explode(',', $configured))));
        }

        if (empty($configured)) {
            return;
        }

        TrustProxies::at($configured === ['*'] ? '*' : $configured);
    }
}
