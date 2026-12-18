<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class StoreCorrectionRequest extends FormRequest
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
            'time_in_at' => ['required', 'date'],
            'time_out_at' => ['required', 'date', 'after:time_in_at'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'breaks' => ['sometimes', 'array', 'max:10'],
            'breaks.*.start_at' => ['required', 'date'],
            'breaks.*.end_at' => ['required', 'date', 'after:breaks.*.start_at'],
        ];
    }
}
