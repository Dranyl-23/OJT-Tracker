<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OjtPolicyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'required_minutes' => $this->required_minutes,
            'prior_rendered_minutes' => (int) ($this->prior_rendered_minutes ?? 0),
            'start_date' => $this->start_date?->format('Y-m-d'),
            'target_end_date' => $this->target_end_date?->format('Y-m-d'),
            'workdays' => $this->workdays ?? [],
            'shift_start' => $this->shift_start ? substr((string) $this->shift_start, 0, 5) : null,
            'shift_end' => $this->shift_end ? substr((string) $this->shift_end, 0, 5) : null,
            'timezone' => $this->timezone,
            'break_policy' => $this->break_policy,
            'fixed_break_minutes' => $this->fixed_break_minutes,
            'breaks_deductible' => (bool) $this->breaks_deductible,
            'grace_minutes' => $this->grace_minutes,
            'rounding_mode' => $this->rounding_mode,
            'rounding_increment_minutes' => $this->rounding_increment_minutes,
            'daily_regular_minutes' => $this->daily_regular_minutes,
            'overtime_enabled' => (bool) $this->overtime_enabled,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
