<?php

namespace App\Modules\Workflow\Domain;

/**
 * The names and texts of a user's CVs and saved answers, trimmed and checked.
 */
final class KitText
{
    public const MAX_NAME_LENGTH = 100;

    public const MAX_NOTE_LENGTH = 500;

    public const MAX_ANSWER_LENGTH = 5000;

    /**
     * @throws InvalidWorkflowInput
     */
    public static function name(string $value): string
    {
        return self::required($value, self::MAX_NAME_LENGTH, 'The name');
    }

    /**
     * @throws InvalidWorkflowInput
     */
    public static function note(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : self::required($value, self::MAX_NOTE_LENGTH, 'The note');
    }

    /**
     * @throws InvalidWorkflowInput
     */
    public static function answer(string $value): string
    {
        return self::required($value, self::MAX_ANSWER_LENGTH, 'The answer');
    }

    private static function required(string $value, int $max, string $name): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidWorkflowInput($name.' is needed.');
        }

        if (mb_strlen($value) > $max) {
            throw new InvalidWorkflowInput("{$name} can be at most {$max} characters.");
        }

        return $value;
    }
}
