<?php

namespace App\Modules\Analytics\Domain;

/**
 * What one counted thing is (docs/08, section 4): a deduplicated vacancy, for
 * market demand, or one board posting, for coverage and source behavior.
 */
enum CountBasis: string
{
    case Vacancies = 'vacancy';
    case Listings = 'listing';

    public function label(): string
    {
        return match ($this) {
            self::Vacancies => 'vacancies',
            self::Listings => 'source listings',
        };
    }
}
