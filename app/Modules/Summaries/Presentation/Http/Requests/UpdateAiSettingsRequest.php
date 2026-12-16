<?php

namespace App\Modules\Summaries\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateAiSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }
}
