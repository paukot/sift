<?php

namespace App\Modules\Workflow\Domain;

/**
 * A user-owned label. The display form keeps the user's casing; the key is its
 * lower-case form, so "Remote" and "remote" are one tag.
 */
final readonly class TagName
{
    public const MAX_LENGTH = 40;

    private function __construct(
        public string $display,
        public string $key,
    ) {}

    /**
     * @throws InvalidWorkflowInput
     */
    public static function from(string $name): self
    {
        $display = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($display === '') {
            throw new InvalidWorkflowInput('A tag needs a name.');
        }

        if (preg_match('/\p{C}/u', $display) === 1) {
            throw new InvalidWorkflowInput('A tag name cannot contain control characters.');
        }

        if (mb_strlen($display) > self::MAX_LENGTH) {
            throw new InvalidWorkflowInput('A tag name can be at most '.self::MAX_LENGTH.' characters.');
        }

        return new self($display, mb_strtolower($display));
    }
}
