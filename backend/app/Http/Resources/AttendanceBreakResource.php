<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceBreakResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $minutes = null;

        if ($this->break_start_at && $this->break_end_at) {
            $minutes = intdiv(max(0, $this->break_end_at->getTimestamp() - $this->break_start_at->getTimestamp()), 60);
        }

        return [
            'id' => $this->id,
            'break_start_at' => $this->break_start_at?->toIso8601ZuluString(),
            'break_end_at' => $this->break_end_at?->toIso8601ZuluString(),
            'minutes' => $minutes,
            'is_open' => $this->break_end_at === null,
        ];
    }
}
