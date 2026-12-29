<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cross-account audit log payload for the Admin Console.
 * Snapshots are strictly limited to operator, auth, and public review events so private student
 * attendance timestamps, breaks, remarks, and daily activity entries are never exposed.
 */
class AdminAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $action = (string) $this->action;
        $exposeSnapshots = str_starts_with($action, 'admin.')
            || str_starts_with($action, 'auth.')
            || str_starts_with($action, 'review.');

        $hasRawSnapshots = $this->before !== null || $this->after !== null;

        $actor = $this->whenLoaded('actor');
        $owner = $this->whenLoaded('subject');

        return [
            'id' => $this->id,
            'action' => $action,
            'auditable_type' => $this->auditable_type ? class_basename($this->auditable_type) : null,
            'auditable_id' => $this->auditable_id,
            'before' => $exposeSnapshots ? $this->before : null,
            'after' => $exposeSnapshots ? $this->after : null,
            'details_redacted' => ! $exposeSnapshots && $hasRawSnapshots,
            'ip' => $this->ip,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'actor' => $this->relationLoaded('actor') && $actor ? [
                'id' => $actor->id,
                'name' => $actor->name,
                'email' => $actor->email,
            ] : null,
            'owner' => $this->relationLoaded('subject') && $owner ? [
                'id' => $owner->id,
                'name' => $owner->name,
                'email' => $owner->email,
            ] : null,
        ];
    }
}
