<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attendance_date' => $this->attendance_date?->format('Y-m-d'),
            'status' => $this->status,
            'time_in_at' => $this->time_in_at?->toIso8601ZuluString(),
            'time_out_at' => $this->time_out_at?->toIso8601ZuluString(),
            'gross_minutes' => $this->gross_minutes,
            'break_minutes' => (int) $this->break_minutes,
            'net_minutes' => $this->net_minutes,
            'rendered_minutes' => $this->rendered_minutes,
            'regular_minutes' => $this->regular_minutes,
            'overtime_minutes' => $this->overtime_minutes,
            'is_late' => (bool) $this->is_late,
            'is_self_corrected' => (bool) $this->is_self_corrected,
            'verification_status' => $this->verification_status,
            'remarks' => $this->remarks,
            'policy_version' => $this->whenLoaded('policy', fn () => $this->policy?->version),
            'policy' => $this->whenLoaded('policy', fn () => new OjtPolicyResource($this->policy)),
            'breaks' => AttendanceBreakResource::collection($this->whenLoaded('breaks')),
            'has_open_break' => $this->whenLoaded(
                'breaks',
                fn () => $this->breaks->contains(fn ($break) => $break->break_end_at === null),
            ),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
