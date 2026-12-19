<?php

namespace App\Http\Requests\Profile;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DeleteAccountRequest extends FormRequest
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

        return [
            'current_password' => $user->hasPassword()
                ? ['required', 'string', 'current_password']
                : ['nullable', 'string'],
            'two_factor_code' => (! $user->hasPassword() && $user->hasTwoFactorEnabled())
                ? ['required', 'string', 'max:32']
                : ['nullable', 'string', 'max:32'],
            'confirmation' => ['required', 'string', 'in:DELETE'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var User|null $user */
                $user = $this->user();
                if (! $user || $user->hasPassword() || ! $user->hasTwoFactorEnabled()) {
                    return;
                }

                $code = (string) $this->input('two_factor_code', '');
                if ($code === '') {
                    return;
                }

                /** @var TwoFactorService $twoFactor */
                $twoFactor = app(TwoFactorService::class);
                $secret = (string) $user->two_factor_secret;
                $valid = $twoFactor->verifyCode($user, $secret, $code)
                    || $twoFactor->consumeRecoveryCode($user, $code);

                if (! $valid) {
                    $validator->errors()->add('two_factor_code', 'The verification code or recovery code is invalid.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.current_password' => 'Your current password is incorrect.',
            'two_factor_code.required' => 'Enter an authenticator or recovery code to confirm deletion.',
            'confirmation.in' => 'Type DELETE in all caps to confirm permanent account deletion.',
        ];
    }
}
