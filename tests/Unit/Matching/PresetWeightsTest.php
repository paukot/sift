<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\PresetComponent;
use App\Modules\Matching\Domain\PresetWeights;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PresetWeightsTest extends TestCase
{
    public function test_the_defaults_are_the_documented_maxima_and_add_up_to_one_hundred(): void
    {
        $weights = PresetWeights::defaults();

        $this->assertSame(25, $weights->pointsFor(PresetComponent::Role));
        $this->assertSame(15, $weights->pointsFor(PresetComponent::Salary));
        $this->assertSame(100, array_sum($weights->toArray()));
        $this->assertSame($weights->toArray(), $weights->normalized());
    }

    public function test_normalisation_always_sums_to_exactly_one_hundred(): void
    {
        $samples = [
            [1, 1, 1, 1, 1, 1, 1, 1],
            [3, 0, 0, 0, 0, 0, 0, 0],
            [7, 11, 13, 17, 19, 23, 29, 31],
            [100, 100, 100, 100, 100, 100, 100, 100],
            [1, 2, 3, 4, 5, 6, 7, 8],
        ];

        foreach ($samples as $sample) {
            $weights = PresetWeights::fromPoints(array_combine(array_column(PresetComponent::cases(), 'value'), $sample));

            $this->assertSame(100, array_sum($weights->normalized()), implode(',', $sample));
        }
    }

    public function test_remainders_go_to_the_largest_fraction_then_component_order(): void
    {
        $weights = PresetWeights::fromPoints(array_combine(array_column(PresetComponent::cases(), 'value'), [1, 1, 1, 0, 0, 0, 0, 0]));

        // 100 / 3 = 33 remainder 1: the first component in order receives it.
        $this->assertSame(['role' => 34, 'skills' => 33, 'seniority' => 33, 'salary' => 0, 'location' => 0, 'contract' => 0, 'freshness' => 0, 'completeness' => 0], $weights->normalized());
    }

    public function test_normalisation_is_a_pure_function(): void
    {
        $points = array_combine(array_column(PresetComponent::cases(), 'value'), [7, 11, 13, 17, 19, 23, 29, 31]);

        $this->assertSame(PresetWeights::fromPoints($points)->normalized(), PresetWeights::fromPoints($points)->normalized());
    }

    public function test_a_negative_missing_or_zero_total_is_refused(): void
    {
        $zero = array_fill_keys(array_column(PresetComponent::cases(), 'value'), 0);

        foreach ([array_merge($zero, ['role' => -1, 'skills' => 5]), array_slice($zero, 1), $zero] as $points) {
            try {
                PresetWeights::fromPoints($points);
                $this->fail('The weights were accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
