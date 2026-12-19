<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReminderPreferencesRequest extends FormRequest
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
            'open_session_reminder_enabled' => ['required', 'boolean'],
            'open_session_reminder_minutes' => ['required', 'integer', 'min:5', 'max:480'],
        ];
    }
}
