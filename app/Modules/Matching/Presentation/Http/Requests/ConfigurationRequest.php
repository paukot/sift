<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * A request that carries a preset configuration as JSON text. The text is
 * decoded here, so the application sees an array; whether the array is a valid
 * configuration is the application's call, and it says so with every violation.
 */
abstract class ConfigurationRequest extends FormRequest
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
        return ['configuration' => ['required', 'string', 'max:60000']];
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws ValidationException
     */
    public function document(): array
    {
        try {
            $decoded = json_decode($this->string('configuration')->toString(), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw ValidationException::withMessages(['configuration' => 'The configuration is not valid JSON: '.$exception->getMessage().'.']);
        }

        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw ValidationException::withMessages(['configuration' => 'The configuration must be a JSON object.']);
        }

        return $decoded;
    }
}
