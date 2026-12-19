<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ErrorMonitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientErrorController extends Controller
{
    public function __invoke(Request $request, ErrorMonitorService $monitor): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'source' => ['nullable', 'string', 'max:255'],
            'stack' => ['nullable', 'string', 'max:4000'],
            'route' => ['nullable', 'string', 'max:255'],
            'component' => ['nullable', 'string', 'max:120'],
            'level' => ['nullable', 'string', 'in:error,warning'],
        ]);

        $monitor->recordClientError($validated, $request->user(), $request->ip());

        return response()->json(['status' => 'accepted'], 202);
    }
}
