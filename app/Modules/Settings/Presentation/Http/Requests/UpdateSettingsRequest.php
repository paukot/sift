<?php

namespace App\Modules\Settings\Presentation\Http\Requests;

use App\Modules\Settings\Application\SettingsForm;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(SettingsForm $form): array
    {
        return $form->rules($this->group());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return app(SettingsForm::class)->attributes($this->group());
    }

    public function group(): string
    {
        return (string) $this->route('group');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(app(SettingsForm::class)->prepare($this->group(), $this->all()));
    }
}
