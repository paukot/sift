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
        return $this->user()?->can('use-sift') === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['from' => ['nullable', 'uuid'], 'archived' => ['nullable', 'boolean'], 'skill' => ['nullable', 'string', 'max:100']];
    }

    public function showArchived(): bool
    {
        return $this->boolean('archived');
    }

    /**
     * A skill the edit form is opened to add, by its code.
     */
    public function skillToAdd(): ?string
    {
        $skill = $this->query('skill');

        return is_string($skill) && $skill !== '' ? $skill : null;
    }

    public function fromVersionId(): ?string
    {
        $from = $this->query('from');

        return is_string($from) && $from !== '' ? $from : null;
    }
}
