<?php

namespace App\Modules\Deduplication\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmDuplicateRequest extends FormRequest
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
            'confirm' => ['required', 'accepted'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }
}
