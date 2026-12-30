<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Strictly public-safe representation for LandingPage testimonials (no user_id or email).
 */
class PublicReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $avatarUrl = null;
        if ((bool) $this->show_avatar) {
            $author = $this->relationLoaded('user') ? $this->user : $this->user()->select(['id', 'avatar_path', 'avatar_updated_at', 'suspended_at'])->first();
            $path = $author?->avatar_path;
            if ($author !== null && ! $author->isSuspended() && is_string($path) && str_starts_with($path, "avatars/{$author->id}/")) {
                $version = $author->avatar_updated_at?->timestamp ?? $this->updated_at?->timestamp ?? 1;
                $avatarUrl = "/api/reviews/{$this->id}/avatar?v={$version}";
            }
        }

        return [
            'id' => $this->id,
            'rating' => (int) $this->rating,
            'headline' => $this->headline,
            'body' => $this->body,
            'display_name' => $this->display_name,
            'display_context' => $this->display_context,
            'avatar_url' => $avatarUrl,
            'is_featured' => (bool) $this->is_featured,
            'published_at' => ($this->moderated_at ?? $this->updated_at ?? $this->created_at)?->toIso8601ZuluString(),
        ];
    }
}
