<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Why two clusters were merged.
 */
enum MergeOrigin: string
{
    case Automatic = 'automatic';
    case SuggestedConfirmed = 'suggested_confirmed';
    case Manual = 'manual';

    public function toDecisionType(): DecisionType
    {
        return match ($this) {
            self::Automatic => DecisionType::Automatic,
            self::SuggestedConfirmed => DecisionType::SuggestedConfirmed,
            self::Manual => DecisionType::Manual,
        };
    }
}
