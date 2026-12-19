<?php

namespace App\Http\Requests\Auth;

use App\Services\TurnstileService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $turnstile = app(TurnstileService::class);
                if (! $turnstile->verify($this->input('turnstile_token'), 'reset_password', $this->ip())) {
                    $validator->errors()->add(
                        'turnstile_token',
                        'Human verification failed or expired. Please complete the check and try again.',
                    );
                }
            },
        ];
    }
}
