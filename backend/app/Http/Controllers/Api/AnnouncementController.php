<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $announcements,
    ) {}

    /**
     * Stateless cached endpoint returning currently active announcements.
     * scope=public returns announcements visible to everyone (audience=all);
     * scope=app returns announcements for signed-in users (audience in [all, authenticated]).
     */
    public function active(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', Rule::in(['public', 'app'])],
        ]);

        $scope = (string) ($validated['scope'] ?? 'public');

        return response()->json([
            'data' => $this->announcements->activeForScope($scope),
        ]);
    }
}
