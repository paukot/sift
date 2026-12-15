<?php

namespace App\Modules\Matching\Presentation\Http;

use App\Modules\Matching\Application\PresetDocumentRejected;
use Illuminate\Validation\ValidationException;

/**
 * Turns the violations of a rejected preset configuration into a validation
 * response that lists every one of them. Each message starts with the dotted
 * path of the field, so the single flash list on the page tells the owner
 * where to look without a second error widget.
 */
final class PresetFormErrors
{
    public static function from(PresetDocumentRejected $invalid): ValidationException
    {
        $messages = [];

        foreach ($invalid->violations as $path => $violations) {
            $messages['configuration.'.$path] = array_map(
                static fn (string $violation): string => $path === '' ? $violation : "{$path}: {$violation}",
                $violations,
            );
        }

        return ValidationException::withMessages($messages === [] ? ['configuration' => $invalid->getMessage()] : $messages);
    }
}
