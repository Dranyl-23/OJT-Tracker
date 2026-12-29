<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_admin' => $this->isAdmin(),
            'is_suspended' => $this->isSuspended(),
            'suspended_at' => $this->suspended_at?->toIso8601ZuluString(),
            'email_verified' => $this->hasVerifiedEmail(),
            'email_verified_at' => $this->email_verified_at?->toIso8601ZuluString(),
            'verification_required' => (bool) config('auth.require_email_verification', false),
            'has_password' => $this->hasPassword(),
            'google_connected' => $this->hasGoogleLinked(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'two_factor_confirmed_at' => $this->two_factor_confirmed_at?->toIso8601ZuluString(),
            'avatar_url' => $this->avatarUrl(),
            'open_session_reminder_enabled' => (bool) ($this->open_session_reminder_enabled ?? true),
            'open_session_reminder_minutes' => (int) ($this->open_session_reminder_minutes ?? 30),
            'onboarding_completed' => $this->hasCompletedOnboarding(),
            'student_profile' => $this->whenLoaded(
                'studentProfile',
                fn () => new StudentProfileResource($this->studentProfile),
            ),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
