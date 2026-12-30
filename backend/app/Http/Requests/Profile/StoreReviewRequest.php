<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'headline' => is_string($this->input('headline')) ? trim($this->input('headline')) : null,
            'body' => is_string($this->input('body')) ? trim($this->input('body')) : '',
            'display_name' => is_string($this->input('display_name')) ? trim($this->input('display_name')) : '',
            'display_context' => is_string($this->input('display_context')) ? trim($this->input('display_context')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'headline' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:12', 'max:600'],
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'display_context' => ['nullable', 'string', 'max:120'],
            'show_avatar' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.min' => 'Choose a rating between 1 and 5 stars.',
            'rating.max' => 'Choose a rating between 1 and 5 stars.',
            'body.min' => 'Share at least a short sentence (12 characters or more) about your experience.',
            'display_name.required' => 'Enter the name you want shown on your review (or use "OJT Intern").',
        ];
    }
}
