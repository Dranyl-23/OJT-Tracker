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

        return response()->json([
            'data' => [
                'turnstile' => [
                    'enabled' => $enabled,
                    'site_key' => $enabled ? $turnstile->siteKey() : null,
                ],
                'client_error_reporting' => (bool) config('services.monitoring.client_errors_enabled', true),
            ],
        ]);
    }
}
