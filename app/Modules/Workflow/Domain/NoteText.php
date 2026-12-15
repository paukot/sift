<?php

namespace App\Modules\Workflow\Domain;

/**
 * The text of a private note, trimmed. Line breaks are kept.
 */
final readonly class NoteText
{
    public const MAX_LENGTH = 5000;

    private function __construct(public string $value) {}

    /**
     * @throws InvalidWorkflowInput
     */
    public static function from(string $text): self
    {
        $value = trim(str_replace("\r\n", "\n", $text));

        if ($value === '') {
            throw new InvalidWorkflowInput('A note cannot be empty.');
        }

        if (preg_match('/[^\P{C}\n\t]/u', $value) === 1) {
            throw new InvalidWorkflowInput('A note cannot contain control characters.');
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw new InvalidWorkflowInput('A note can be at most '.self::MAX_LENGTH.' characters.');
        }

        return new self($value);
    }
}
