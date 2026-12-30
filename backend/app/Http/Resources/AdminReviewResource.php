<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Moderation payload for the operator Admin Dashboard.
 * Exposes review content + aggregate author context only — never private attendance/activity details.
 */
class AdminReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $author = $this->whenLoaded('user');

        return [
            'id' => $this->id,
            'rating' => (int) $this->rating,
            'headline' => $this->headline,
            'body' => $this->body,
            'display_name' => $this->display_name,
            'display_context' => $this->display_context,
            'show_avatar' => (bool) $this->show_avatar,
            'status' => $this->status,
            'is_featured' => (bool) $this->is_featured,
            'admin_notes' => $this->admin_notes,
            'moderated_at' => $this->moderated_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
            'author' => $this->relationLoaded('user') && $author ? [
                'id' => $author->id,
                'name' => $author->name,
                'email' => $author->email,
                'email_verified' => $author->hasVerifiedEmail(),
                'completed_sessions' => (int) ($author->completed_sessions_count ?? 0),
                'joined_at' => $author->created_at?->toIso8601ZuluString(),
            ] : null,
        ];
    }
}
