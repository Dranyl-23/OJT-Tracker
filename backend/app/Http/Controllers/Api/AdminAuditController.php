<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminAuditLogResource;
use App\Models\AuditLog;
use App\Support\SqlLike;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminAuditController extends Controller
{
    private const CATEGORIES = [
        'all',
        'admin',
        'auth',
        'review',
        'profile',
        'attendance',
        'correction',
        'activity',
        'reports',
        'verification',
        'settings',
        'term',
        'calendar',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'category' => ['nullable', Rule::in(self::CATEGORIES)],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        $category = (string) ($validated['category'] ?? 'all');
        $search = trim((string) ($validated['q'] ?? ''));
        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = AuditLog::query()
            ->with([
                'actor:id,name,email',
                'subject:id,name,email',
            ]);

        if ($category !== 'all') {
            $query->where('action', 'like', $category.'.%');
        }

        // Never search inside before/after JSON blobs so private student content cannot be probed.
        if ($search !== '') {
            $like = SqlLike::contains($search);
            $query->where(static function ($nested) use ($like): void {
                $nested
                    ->where('action', 'like', $like)
                    ->orWhere('ip', 'like', $like)
                    ->orWhereHas('actor', static function ($userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    })
                    ->orWhereHas('subject', static function ($userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $logs = $query
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return AdminAuditLogResource::collection($logs);
    }
}
