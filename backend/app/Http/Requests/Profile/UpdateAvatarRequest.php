<?php

namespace App\Http\Requests\Profile;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class UpdateAvatarRequest extends FormRequest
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
            'avatar' => [
                'bail',
                'required',
                'file',
                'image',
                'mimes:jpeg,jpg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120',
                Rule::dimensions()
                    ->minWidth(32)
                    ->minHeight(32)
                    ->maxWidth(4096)
                    ->maxHeight(4096),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $realPath = $value->getRealPath();
                    $info = is_string($realPath) && $realPath !== '' ? @getimagesize($realPath) : false;

                    if (! is_array($info) || ! in_array($info[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                        $fail('The profile photo must be a valid JPEG, PNG, or WebP image.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => 'Please choose an image file to upload.',
            'avatar.image' => 'Profile photo must be a JPEG, PNG, or WebP image.',
            'avatar.mimes' => 'Profile photo must be a JPEG, PNG, or WebP image.',
            'avatar.mimetypes' => 'Profile photo must be a JPEG, PNG, or WebP image.',
            'avatar.max' => 'Profile photo must be 5 MB or smaller.',
            'avatar.dimensions' => 'Profile photo dimensions must be between 32×32 and 4096×4096 pixels.',
        ];
    }
}
