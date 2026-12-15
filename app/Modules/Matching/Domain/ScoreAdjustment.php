<?php

namespace App\Modules\Matching\Domain;

/**
 * A fixed point change applied after the components, so the final score always
 * reconciles as: sum of component points plus adjustments, clamped to 0..100.
 */
final readonly class ScoreAdjustment
{
    public function __construct(
        public ReasonCode $reason,
        public int $points,
    ) {}

    /**
     * @return array{reason: string, points: int}
     */
    public function toArray(): array
    {
        return ['reason' => $this->reason->value, 'points' => $this->points];
    }
}
