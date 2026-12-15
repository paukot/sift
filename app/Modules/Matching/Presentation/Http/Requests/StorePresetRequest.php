<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

final class StorePresetRequest extends ConfigurationRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'description' => ['nullable', 'string', 'max:500'],
            'priority' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function description(): ?string
    {
        $description = trim($this->string('description')->toString());

        return $description === '' ? null : $description;
    }

    public function priorityValue(): int
    {
        return $this->integer('priority');
    }
}
