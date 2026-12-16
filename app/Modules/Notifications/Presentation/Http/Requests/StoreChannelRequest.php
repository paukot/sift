<?php

namespace App\Modules\Notifications\Presentation\Http\Requests;

use App\Modules\Notifications\Application\Data\NotificationInputChoices;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreChannelRequest extends FormRequest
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
            'type' => ['required', 'string', Rule::in(NotificationInputChoices::channelTypes())],
            'name' => ['required', 'string', 'max:120'],
            'discord_user_id' => ['nullable', 'string', 'max:64'],
            'webhook_url' => ['nullable', 'string', 'max:512'],
            'fallback_channel_id' => ['nullable', 'uuid'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }

    public function channelType(): string
    {
        return (string) $this->validated('type');
    }
}
