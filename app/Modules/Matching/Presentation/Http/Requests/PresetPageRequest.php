<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A page or read action on presets that carries no input of its own.
 */
final class PresetPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['from' => ['nullable', 'uuid'], 'archived' => ['nullable', 'boolean']];
    }

    public function showArchived(): bool
    {
        return $this->boolean('archived');
    }

    public function fromVersionId(): ?string
    {
        $from = $this->query('from');

        return is_string($from) && $from !== '' ? $from : null;
    }
}
