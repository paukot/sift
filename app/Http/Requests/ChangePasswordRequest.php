<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public const MINIMUM_LENGTH = 12;

    public function authorize(): bool
    {
        return $this->user()?->can('use-sift') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::min(self::MINIMUM_LENGTH), 'confirmed'],
        ];
    }
}
