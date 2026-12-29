<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminAnnouncementResource;
use App\Models\Announcement;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminAnnouncementController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $announcements,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $rows = Announcement::query()
            ->with('creator:id,name,email')
            ->orderByDesc('is_active')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return AdminAnnouncementResource::collection($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        /** @var User $actor */
        $actor = $request->user();
        $created = $this->announcements->create($validated, $actor);

        return response()->json([
            'data' => (new AdminAnnouncementResource($created))->resolve(),
            'message' => 'Announcement published.',
        ], 201);
    }

    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $validated = $this->validatePayload($request);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->announcements->update($announcement, $validated, $actor);

        return response()->json([
            'data' => (new AdminAnnouncementResource($updated))->resolve(),
            'message' => 'Announcement updated.',
        ]);
    }

    public function destroy(Request $request, Announcement $announcement): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->announcements->delete($announcement, $actor);

        return response()->json([
            'message' => 'Announcement deleted.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        $endsRules = ['nullable', 'date'];
        if (filled($request->input('starts_at'))) {
            $endsRules[] = 'after_or_equal:starts_at';
        }

        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:600'],
            'tone' => ['required', Rule::in(Announcement::TONES)],
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => $endsRules,
        ]);
    }
}
