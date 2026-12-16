<?php

namespace App\Modules\Notifications\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class VerifyChannelRequest extends FormRequest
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
        return [
            'code' => ['required', 'string', 'min:4', 'max:16'],
        ];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }
}
