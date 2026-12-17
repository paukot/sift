<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The admin asks for a manual poll of every enabled source. There is no input:
 * each source's policy decides whether its poll is queued.
 */
final class StartAllSourceRunsRequest extends FormRequest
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
