<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OjtTermResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'company' => $this->company,
            'supervisor_name' => $this->supervisor_name,
            'is_active' => (bool) $this->is_active,
            'is_archived' => $this->isArchived(),
            'archived_at' => $this->archived_at?->toIso8601ZuluString(),
            'rendered_minutes' => isset($this->rendered_minutes) ? (int) $this->rendered_minutes : null,
            'prior_rendered_minutes' => isset($this->prior_rendered_minutes) ? (int) $this->prior_rendered_minutes : null,
            'logged_rendered_minutes' => isset($this->logged_rendered_minutes) ? (int) $this->logged_rendered_minutes : null,
            'required_minutes' => isset($this->required_minutes) ? (int) $this->required_minutes : null,
            'sessions_count' => isset($this->sessions_count) ? (int) $this->sessions_count : null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
