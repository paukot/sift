<?php

namespace App\Modules\Matching\Domain;

/**
 * The scored components of a match (docs/06, section 5), in the fixed order
 * used wherever components are listed, rounded or serialised. The order is part
 * of the ranking contract: it decides who receives a rounding remainder.
 */
enum PresetComponent: string
{
    case Role = 'role';
    case Skills = 'skills';
    case Seniority = 'seniority';
    case Salary = 'salary';
    case Location = 'location';
    case Contract = 'contract';
    case Freshness = 'freshness';
    case Completeness = 'completeness';

    /**
     * The default maximum of the component. The defaults add up to 100.
     */
    public function defaultWeight(): int
    {
        return match ($this) {
            self::Role, self::Skills => 25,
            self::Salary => 15,
            self::Seniority, self::Location => 10,
            self::Contract, self::Freshness, self::Completeness => 5,
        };
    }
}
