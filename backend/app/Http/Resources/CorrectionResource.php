<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CorrectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attendance_record_id' => $this->attendance_record_id,
            'status' => $this->status,
            'reason' => $this->reason,
            'proposed_time_in_at' => $this->proposed_time_in_at?->toIso8601ZuluString(),
            'proposed_time_out_at' => $this->proposed_time_out_at?->toIso8601ZuluString(),
            'proposed_breaks' => $this->proposed_breaks,
            'original_snapshot' => $this->original_snapshot,
            'review_notes' => $this->review_notes,
            'reviewed_by' => $this->reviewed_by,
            'reviewer_name' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'reviewed_at' => $this->reviewed_at?->toIso8601ZuluString(),
            'applied_at' => $this->applied_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
