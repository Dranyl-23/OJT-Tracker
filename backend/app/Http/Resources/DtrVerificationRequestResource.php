<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DtrVerificationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ojt_term_id' => $this->ojt_term_id,
            'reference_code' => $this->reference_code,
            'from_date' => $this->from_date?->format('Y-m-d'),
            'to_date' => $this->to_date?->format('Y-m-d'),
            'expected_supervisor_name' => $this->expected_supervisor_name,
            'expected_supervisor_email' => $this->expected_supervisor_email,
            'sessions_count' => (int) $this->sessions_count,
            'rendered_minutes' => (int) $this->rendered_minutes,
            'status' => $this->status,
            'effective_status' => $this->effectiveStatus(),
            'is_stale' => (bool) ($this->getAttribute('is_stale') ?? false),
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'revoked_at' => $this->revoked_at?->toIso8601ZuluString(),
            'reviewed_at' => $this->reviewed_at?->toIso8601ZuluString(),
            'reviewer_name' => $this->reviewer_name,
            'reviewer_title' => $this->reviewer_title,
            'reviewer_email' => $this->reviewer_email,
            'reviewer_remarks' => $this->reviewer_remarks,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
