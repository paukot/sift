<?php

namespace App\Modules\Analytics\Domain;

/**
 * The distribution of one compatible salary context: the same currency, period,
 * tax basis and contract. Quartiles are taken over the midpoint of each stated
 * range (the single figure when only one end is stated), with linear
 * interpolation between neighbours; min and max are the outermost stated ends.
 * Amounts are minor units.
 */
final readonly class SalaryDistribution
{
    private function __construct(
        public int $sample,
        public int $min,
        public int $lowerQuartile,
        public int $median,
        public int $upperQuartile,
        public int $max,
    ) {}

    /**
     * @param  non-empty-list<array{min: int|null, max: int|null, count: int}>  $ranges
     */
    public static function of(array $ranges): self
    {
        $midpoints = [];
        $lows = [];
        $highs = [];

        foreach ($ranges as $range) {
            $low = $range['min'] ?? $range['max'] ?? 0;
            $high = $range['max'] ?? $range['min'] ?? 0;
            $lows[] = $low;
            $highs[] = $high;

            for ($i = 0; $i < $range['count']; $i++) {
                $midpoints[] = intdiv($low + $high, 2);
            }
        }

        sort($midpoints);

        return new self(
            count($midpoints),
            min($lows),
            self::percentile($midpoints, 0.25),
            self::percentile($midpoints, 0.5),
            self::percentile($midpoints, 0.75),
            max($highs),
        );
    }

    /**
     * @param  list<int>  $sorted
     */
    private static function percentile(array $sorted, float $fraction): int
    {
        if ($sorted === []) {
            return 0;
        }

        $position = (count($sorted) - 1) * $fraction;
        $below = (int) floor($position);
        $above = (int) ceil($position);

        return (int) round($sorted[$below] + ($sorted[$above] - $sorted[$below]) * ($position - $below));
    }
}
