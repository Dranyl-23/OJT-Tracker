<?php

namespace App\Http\Requests\Terms;

use Illuminate\Foundation\Http\FormRequest;

class SaveTermRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'company' => ['nullable', 'string', 'max:160'],
            'supervisor_name' => ['nullable', 'string', 'max:160'],
            'required_minutes' => ['sometimes', 'integer', 'min:1', 'max:600000'],
            'prior_rendered_minutes' => ['sometimes', 'integer', 'min:0', 'max:600000'],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'target_end_date' => ['nullable', 'date_format:Y-m-d'],
            'make_active' => ['sometimes', 'boolean'],
        ];
    }
}
