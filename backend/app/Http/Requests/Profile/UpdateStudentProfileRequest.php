<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStudentProfileRequest extends FormRequest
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
            'student_no' => ['nullable', 'string', 'max:60'],
            'school' => ['nullable', 'string', 'max:160'],
            'course' => ['nullable', 'string', 'max:160'],
            'company' => ['nullable', 'string', 'max:160'],
            'supervisor_name' => ['nullable', 'string', 'max:160'],
            'contact_number' => ['nullable', 'string', 'max:40'],
        ];
    }
}
