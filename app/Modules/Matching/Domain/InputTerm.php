<?php

namespace App\Modules\Matching\Domain;

/**
 * One technology term of a listing snapshot. `ancestors` is the chain of its
 * parents in the taxonomy (php-8 has php), supplied by the caller so the domain
 * stays free of persistence: a term covers a preset term when it IS that term or
 * is a descendant of it.
 */
final readonly class InputTerm
{
    /**
     * @param  list<string>  $ancestors
     */
    public function __construct(
        public string $code,
        public TermLevel $level,
        public array $ancestors = [],
    ) {}

    public function covers(string $presetCode): bool
    {
        return $this->code === $presetCode || in_array($presetCode, $this->ancestors, true);
    }
}
