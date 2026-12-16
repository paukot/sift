<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ManagePeopleRequest extends FormRequest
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
        return [];
    }
}
