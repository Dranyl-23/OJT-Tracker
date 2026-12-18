<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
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
