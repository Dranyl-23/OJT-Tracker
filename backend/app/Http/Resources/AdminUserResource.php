<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Operator user directory payload — exposes account status and aggregate active-term progress only.
 * Never exposes passwords, 2FA secrets, private attendance remarks, breaks, or activity diaries.
 */
class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $termProgress = $this->getAttribute('admin_term_progress');
        $lastActive = $this->getAttribute('last_attendance_at');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role ?? 'student',
            'is_admin' => $this->isAdmin(),
            'is_env_admin' => $this->isEnvAdmin(),
            'is_self' => $request->user()?->id === $this->id,
            'email_verified' => $this->hasVerifiedEmail(),
            'email_verified_at' => $this->email_verified_at?->toIso8601ZuluString(),
            'has_password' => $this->hasPassword(),
            'google_connected' => $this->hasGoogleLinked(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'is_suspended' => $this->isSuspended(),
            'suspended_at' => $this->suspended_at?->toIso8601ZuluString(),
            'suspended_reason' => $this->suspended_reason,
            'completed_sessions' => (int) ($this->completed_sessions_count ?? 0),
            'active_term' => is_array($termProgress) ? $termProgress : null,
            'last_active_at' => $lastActive
                ? CarbonImmutable::parse((string) $lastActive, 'UTC')->toIso8601ZuluString()
                : null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
