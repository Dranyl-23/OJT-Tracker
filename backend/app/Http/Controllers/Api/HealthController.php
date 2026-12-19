<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbStatus = 'ok';
        $storageStatus = 'ok';

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $dbStatus = 'unavailable';
        }

        try {
            Storage::disk((string) config('filesystems.avatar_disk', 'local'))->exists('.health-probe');
        } catch (Throwable) {
            $storageStatus = 'unavailable';
        }

        $healthy = $dbStatus === 'ok' && $storageStatus === 'ok';

        return response()->json([
            'status' => $healthy ? 'ok' : 'error',
            'database' => $dbStatus,
            'storage' => $storageStatus,
            'timestamp' => now('UTC')->toIso8601ZuluString(),
        ], $healthy ? 200 : 503);
    }
}
