<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Activation changes what the feed shows and starts a recalculation, so the
 * server asks for the confirmation itself instead of trusting that the page
 * showed a dialog.
 */
final class ActivatePresetVersionRequest extends FormRequest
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
        return ['confirm' => ['accepted']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirm.accepted' => 'Confirm the activation first: it changes the feed and recalculates every listing.'];
    }
}
