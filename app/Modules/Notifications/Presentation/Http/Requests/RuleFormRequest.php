<?php

namespace App\Modules\Notifications\Presentation\Http\Requests;

use App\Modules\Notifications\Application\Data\NotificationInputChoices;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation and typed accessors for notification rule create and update requests.
 */
abstract class RuleFormRequest extends FormRequest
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
            'channel_id' => ['required', 'uuid'],
            'role_preset_id' => ['nullable', 'uuid'],
            'event_types' => ['required', 'array', 'min:1'],
            // Source health alerts are about operating the sources, so only the owner can ask for them.
            'event_types.*' => ['required', 'string', Rule::in($this->user()?->can('operate-sources') === true
                ? NotificationInputChoices::eventTypes()
                : array_values(array_diff(NotificationInputChoices::eventTypes(), NotificationInputChoices::OPERATOR_EVENT_TYPES)))],
            'min_score' => ['required', 'integer', 'min:0', 'max:100'],
            'delivery_mode' => ['required', 'string', Rule::in(NotificationInputChoices::deliveryModes())],
            'digest_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'quiet_hours_enabled' => ['required', 'boolean'],
            'quiet_hours_start' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'quiet_hours_end' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'quiet_hours_timezone' => ['required', 'string', 'timezone'],
            'max_immediate_per_hour' => ['required', 'integer', 'min:1', 'max:100'],
            'max_immediate_per_day' => ['required', 'integer', 'min:1', 'max:500'],
            'material_change_cooldown_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }

    /**
     * @return list<string>
     */
    public function eventTypes(): array
    {
        /** @var list<string> $raw */
        $raw = $this->validated('event_types');

        return array_values(array_unique($raw));
    }

    public function deliveryMode(): string
    {
        return (string) $this->validated('delivery_mode');
    }
}
