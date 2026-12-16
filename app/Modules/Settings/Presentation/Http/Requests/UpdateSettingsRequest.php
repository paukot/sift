<?php

namespace App\Modules\Settings\Presentation\Http\Requests;

use App\Modules\Settings\Application\SettingsForm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach (app(SettingsForm::class)->crossFieldErrors($this->group(), $this->all()) as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            },
        ];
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
