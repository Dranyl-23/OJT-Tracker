<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SystemHealthService;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(SystemHealthService $health): JsonResponse
    {
        $probe = $health->probe();

        return response()->json([
            'status' => $probe['status'],
            'database' => $probe['database'],
            'storage' => $probe['storage'],
            'redis' => $probe['redis'],
            'timestamp' => $probe['timestamp'],
        ], $probe['healthy'] ? 200 : 503);
    }
}
