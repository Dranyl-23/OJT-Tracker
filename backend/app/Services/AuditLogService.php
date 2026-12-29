<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogService
{
    /**
     * Append an audit entry. Audit rows are never updated or deleted by the application.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function log(
        ?User $actor,
        string $action,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?int $ownerId = null,
    ): AuditLog {
        $request = request();

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'user_id' => $ownerId ?? $actor?->id,
            'action' => $action,
            'auditable_type' => $subject ? $subject::class : null,
            'auditable_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null
                ? mb_substr((string) $request->userAgent(), 0, 255)
                : null,
        ]);
    }
}
