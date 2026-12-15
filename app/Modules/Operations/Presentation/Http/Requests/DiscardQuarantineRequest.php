<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DiscardQuarantineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');

        if (is_string($note)) {
            $this->merge(['note' => trim($note)]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function note(): string
    {
        return (string) $this->validated('note');
    }
}
