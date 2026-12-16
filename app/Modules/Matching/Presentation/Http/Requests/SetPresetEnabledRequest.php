<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The owner switches a preset on or off.
 */
final class SetPresetEnabledRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }

    public function wantsEnabled(): bool
    {
        return $this->boolean('enabled');
    }
}
