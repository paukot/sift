<?php

namespace App\Modules\Analytics\Domain;

/**
 * The change between two counts, always with the absolute numbers. A percentage
 * over a small baseline is flagged: a rise from 1 to 3 is +200% and still only
 * two vacancies (docs/08, section 6).
 */
final readonly class Change
{
    public const MINIMUM_BASELINE = 10;

    private function __construct(
        public int $before,
        public int $after,
        public int $absolute,
        public ?float $percent,
        public bool $smallBaseline,
    ) {}

    public static function between(int $before, int $after): self
    {
        return new self(
            $before,
            $after,
            $after - $before,
            $before === 0 ? null : round(($after - $before) / $before * 100, 1),
            $before < self::MINIMUM_BASELINE,
        );
    }
}
