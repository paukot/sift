<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class QuarantineIndexRequest extends FormRequest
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
        return [
            'source' => ['nullable', 'string', 'max:64'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    public function sourceCode(): ?string
    {
        $value = $this->validated('source');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function pageNumber(): int
    {
        return $this->integer('page', 1);
    }
}
