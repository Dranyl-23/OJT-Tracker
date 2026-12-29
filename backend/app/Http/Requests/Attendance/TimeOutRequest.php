<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class TimeOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $title = is_string($this->input('activity_title')) ? trim($this->input('activity_title')) : null;
        $description = is_string($this->input('activity_description')) ? trim($this->input('activity_description')) : null;
        $remarks = is_string($this->input('remarks')) ? trim($this->input('remarks')) : null;

        $this->merge([
            'activity_title' => $title !== '' ? $title : null,
            'activity_description' => $description !== '' ? $description : null,
            'remarks' => $remarks !== '' ? $remarks : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'activity_title' => ['nullable', 'required_with:activity_description', 'string', 'max:160'],
            'activity_description' => ['nullable', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'activity_title.required_with' => 'Add a short activity title when entering notes.',
        ];
    }
}
