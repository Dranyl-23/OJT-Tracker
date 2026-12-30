<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => (int) $this->rating,
            'headline' => $this->headline,
            'body' => $this->body,
            'display_name' => $this->display_name,
            'display_context' => $this->display_context,
            'show_avatar' => (bool) $this->show_avatar,
            'status' => $this->status,
            'moderated_at' => $this->moderated_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
