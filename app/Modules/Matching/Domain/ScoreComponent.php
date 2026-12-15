<?php

namespace App\Modules\Matching\Domain;

/**
 * The score of one component: its normalised maximum, the fraction earned in
 * permille (0 to 1000) and the integer points that follow from both under the
 * documented rounding (half up).
 */
final readonly class ScoreComponent
{
    public function __construct(
        public PresetComponent $component,
        public int $maxPoints,
        public int $permille,
        public int $points,
    ) {}

    /**
     * Points for a maximum and a fraction in permille, rounding half up. Pure
     * integer arithmetic, so it cannot differ between machines.
     */
    public static function pointsFor(int $maxPoints, int $permille): int
    {
        return intdiv($maxPoints * $permille + 500, 1000);
    }

    /**
     * @return array{component: string, maxPoints: int, permille: int, points: int}
     */
    public function toArray(): array
    {
        return ['component' => $this->component->value, 'maxPoints' => $this->maxPoints, 'permille' => $this->permille, 'points' => $this->points];
    }
}
