<?php

namespace App\Modules\Notifications\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateChannelRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'enabled' => ['required', 'boolean'],
            'fallback_channel_id' => ['nullable', 'uuid'],
            'webhook_url' => ['nullable', 'string', 'max:512'],
        ];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }
}
