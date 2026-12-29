<?php

namespace App\Http\Resources;

use App\Services\DutyHoursCalculatorService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $shiftEndAt = null;
        if ($this->status === 'open' && $this->relationLoaded('policy') && $this->policy?->shift_end && $this->attendance_date) {
            $calculator = app(DutyHoursCalculatorService::class);
            $timezone = $calculator->timezone($this->policy);
            $localEnd = CarbonImmutable::createFromFormat(
                'Y-m-d H:i:s',
                $this->attendance_date->format('Y-m-d').' '.$calculator->normalizeTime($this->policy->shift_end),
                $timezone,
            );
            if ($localEnd !== false) {
                if ($this->policy->shift_start) {
                    $startNorm = $calculator->normalizeTime($this->policy->shift_start);
                    $endNorm = $calculator->normalizeTime($this->policy->shift_end);
                    if ($endNorm <= $startNorm) {
                        $localEnd = $localEnd->addDay();
                    }
                }
                $shiftEndAt = $localEnd->utc()->toIso8601ZuluString();
            }
        }

        return [
            'id' => $this->id,
            'ojt_term_id' => $this->ojt_term_id,
            'attendance_date' => $this->attendance_date?->format('Y-m-d'),
            'status' => $this->status,
            'time_in_at' => $this->time_in_at?->toIso8601ZuluString(),
            'time_out_at' => $this->time_out_at?->toIso8601ZuluString(),
            'shift_end_at' => $shiftEndAt,
            'reminder_sent_at' => $this->reminder_sent_at?->toIso8601ZuluString(),
            'gross_minutes' => $this->gross_minutes,
            'break_minutes' => (int) $this->break_minutes,
            'net_minutes' => $this->net_minutes,
            'rendered_minutes' => $this->rendered_minutes,
            'regular_minutes' => $this->regular_minutes,
            'overtime_minutes' => $this->overtime_minutes,
            'is_late' => (bool) $this->is_late,
            'is_self_corrected' => (bool) $this->is_self_corrected,
            'verification_status' => $this->verification_status,
            'verified_at' => $this->verified_at?->toIso8601ZuluString(),
            'verification' => $this->whenLoaded('verificationRequest', function () {
                if (! $this->verificationRequest || $this->verification_status !== 'verified') {
                    return null;
                }

                return [
                    'reference_code' => $this->verificationRequest->reference_code,
                    'reviewer_name' => $this->verificationRequest->reviewer_name,
                    'reviewer_title' => $this->verificationRequest->reviewer_title,
                    'reviewed_at' => $this->verificationRequest->reviewed_at?->toIso8601ZuluString(),
                ];
            }),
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
