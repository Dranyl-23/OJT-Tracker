<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TurnstileService;
use Illuminate\Http\JsonResponse;

class ConfigController extends Controller
{
    public function __invoke(TurnstileService $turnstile): JsonResponse
    {
        $enabled = $turnstile->isEnabled();
        $googleEnabled = filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));

        return response()->json([
            'data' => [
                'turnstile' => [
                    'enabled' => $enabled,
                    'site_key' => $enabled ? $turnstile->siteKey() : null,
                ],
                'oauth' => [
                    'google' => $googleEnabled,
                ],
                'client_error_reporting' => (bool) config('services.monitoring.client_errors_enabled', true),
            ],
        ]);
    }
}
