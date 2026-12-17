<?php

namespace App\Modules\Listings\Domain;

/**
 * How strongly a listing asks for a term. A board that does not say reports
 * `mentioned`; nothing is promoted to `required` by guessing.
 */
enum TermRequirement: string
{
    case Required = 'required';
    case Preferred = 'preferred';
    case Optional = 'optional';
    case Mentioned = 'mentioned';
    case Excluded = 'excluded';

    /**
     * Strength used when several raw labels of one listing name the same
     * term: the strongest level wins. The order matches Matching's
     * `TermLevel::strength()` (a mentioned term counts as asked for, so it
     * outranks preferred and optional).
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
