<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The admin asks for a manual poll of a source. There is no input: the source
 * comes from the URL and the policy decides whether the poll is queued.
 */
final class StartSourceRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }
}
