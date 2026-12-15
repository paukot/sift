<?php

namespace App\Modules\Matching\Domain;

/**
 * How strongly a listing asks for a technology term. Mentioned is the level of
 * a term the source lists without saying whether it is needed; it is treated as
 * a requirement when a preset requires the term, because the listing names it
 * as part of the role's stack, and it never disqualifies a listing on its own.
 */
enum TermLevel: string
{
    case Required = 'required';
    case Preferred = 'preferred';
    case Optional = 'optional';
    case Mentioned = 'mentioned';
    case Excluded = 'excluded';

    /**
     * Whether the term counts towards a REQUIRED preset term.
     */
    public function satisfiesRequirement(): bool
    {
        return $this === self::Required || $this === self::Mentioned;
    }

    /**
     * Whether the term counts towards a PREFERRED preset term: anything the
     * listing asks for or offers, except an explicit exclusion.
     */
    public function isPresent(): bool
    {
        return $this !== self::Excluded;
    }

    /**
     * Strength used to pick the strongest of several terms that cover one preset
     * term. Higher is stronger.
     */
    public function strength(): int
    {
        return match ($this) {
            self::Required => 4,
            self::Mentioned => 3,
            self::Preferred => 2,
            self::Optional => 1,
            self::Excluded => 0,
        };
    }
}
