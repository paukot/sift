<?php

namespace App\Modules\Matching\Domain;

use RuntimeException;

/**
 * A preset configuration that cannot be stored. It carries every violation at
 * once, keyed by the dotted path of the offending field, so a form can show
 * them all instead of one per attempt.
 */
final class InvalidPresetConfiguration extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $violations  messages by dotted field path
     */
    public function __construct(public readonly array $violations)
    {
        parent::__construct('The preset configuration is invalid: '.implode(', ', array_keys($violations)).'.');
    }

    /**
     * @param  array<string, list<string>>  $violations
     */
    public static function because(array $violations): self
    {
        return new self($violations);
    }

    public function has(string $path): bool
    {
        return isset($this->violations[$path]);
    }
}
