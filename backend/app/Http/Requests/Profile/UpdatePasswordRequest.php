<?php

namespace App\Http\Requests\Profile;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $hasPassword = $user->hasPassword();

        $newPasswordRules = ['required', 'confirmed', Password::min(8)->letters()->numbers()];
        if ($hasPassword) {
            $newPasswordRules[] = 'different:current_password';
        }

        return [
            'current_password' => $hasPassword ? ['required', 'string', 'current_password'] : ['nullable', 'string'],
            'password' => $newPasswordRules,
        ];
    }
}
