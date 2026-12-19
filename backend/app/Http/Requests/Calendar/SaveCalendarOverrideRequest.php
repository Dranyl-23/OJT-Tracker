<?php

namespace App\Http\Requests\Calendar;

use App\Models\CalendarOverride;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCalendarOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'override_date' => ['required', 'date_format:Y-m-d'],
            'type' => ['required', 'string', Rule::in(CalendarOverride::TYPES)],
            'label' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
