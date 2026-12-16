<?php

namespace App\Modules\Deduplication\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RejectDuplicateRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
