<?php

namespace App\Modules\Analytics\Domain;

/**
 * Trailing average over the last `$window` points. The first points have fewer
 * than a full window behind them, so they have no average rather than a
 * misleading one.
 */
final class RollingAverage
{
    /**
     * @param  list<int>  $values
     * @return list<float|null>
     */
    public static function of(array $values, int $window = 7): array
    {
        $averages = [];

        foreach (array_keys($values) as $index) {
            $averages[] = $index + 1 < $window
                ? null
                : round(array_sum(array_slice($values, $index + 1 - $window, $window)) / $window, 1);
        }

        return $averages;
    }
}
