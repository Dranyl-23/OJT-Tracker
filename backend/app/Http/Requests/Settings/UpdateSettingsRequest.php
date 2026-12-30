<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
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
            'required_minutes' => ['required', 'integer', 'min:1', 'max:600000'],
            'prior_rendered_minutes' => ['sometimes', 'integer', 'min:0', 'max:600000'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'target_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'workdays' => ['required', 'array', 'min:1', 'max:7'],
            'workdays.*' => ['required', 'integer', 'distinct', 'between:1,7'],
            'shift_start' => ['nullable', 'required_with:shift_end', 'date_format:H:i'],
            'shift_end' => ['nullable', 'required_with:shift_start', 'date_format:H:i'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'break_policy' => ['required', 'string', Rule::in(['none', 'fixed', 'manual'])],
            'fixed_break_minutes' => ['required', 'integer', 'min:0', 'max:720'],
            'breaks_deductible' => ['required', 'boolean'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'rounding_mode' => ['required', 'string', Rule::in(['none', 'floor', 'nearest', 'ceiling'])],
            'rounding_increment_minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'daily_regular_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'overtime_enabled' => ['required', 'boolean'],
        ];
    }
}
