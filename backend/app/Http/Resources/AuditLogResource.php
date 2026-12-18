<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'auditable_type' => $this->auditable_type ? class_basename($this->auditable_type) : null,
            'auditable_id' => $this->auditable_id,
            'actor_id' => $this->actor_id,
            'before' => $this->before,
            'after' => $this->after,
            'ip' => $this->ip,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
