<?php

namespace App\Modules\Matching\Domain;

use InvalidArgumentException;

/**
 * The maximum points of each component. Weights are configurable but always
 * normalise to a total of 100 (docs/06, section 5), so a preset may be written
 * with any non-negative integers whose sum is positive.
 */
final readonly class PresetWeights
{
    /**
     * @param  array<string, int>  $points  non-negative integer by PresetComponent value, every component present
     */
    private function __construct(private array $points) {}

    public static function defaults(): self
    {
        $points = [];

        foreach (PresetComponent::cases() as $component) {
            $points[$component->value] = $component->defaultWeight();
        }

        return new self($points);
    }

    /**
     * @param  array<string, int>  $points  by PresetComponent value
     */
    public static function fromPoints(array $points): self
    {
        $complete = [];

        foreach (PresetComponent::cases() as $component) {
            $value = $points[$component->value] ?? throw new InvalidArgumentException("Missing weight for {$component->value}.");

            if ($value < 0) {
                throw new InvalidArgumentException("The weight of {$component->value} is negative.");
            }

            $complete[$component->value] = $value;
        }

        if (array_sum($complete) <= 0) {
            throw new InvalidArgumentException('The weights add up to zero and cannot be normalised.');
        }

        return new self($complete);
    }

    /**
     * A copy with one component weighted 0, for a preset that leaves that
     * component out, so the others share the 100 points. When nothing else
     * carries weight the default weights stand in for the rest.
     */
    public function withoutComponent(PresetComponent $left): self
    {
        $points = [...$this->points, $left->value => 0];

        if (array_sum($points) > 0) {
            return new self($points);
        }

        return new self([...self::defaults()->points, $left->value => 0]);
    }

    public function pointsFor(PresetComponent $component): int
    {
        return $this->points[$component->value];
    }

    /**
     * The weights as configured, in component order.
     *
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return $this->points;
    }

    /**
     * The weights scaled to exactly 100 points. Each weight is floored in
     * proportion; the remaining points go to the largest fractional parts,
     * ties broken by component order. The result is a pure function of the
     * configured weights.
     *
     * @return array<string, int>
     */
    public function normalized(): array
    {
        $total = array_sum($this->points);
        $floors = [];
        $remainders = [];

        foreach ($this->points as $key => $value) {
            $scaled = $value * 100;
            $floors[$key] = intdiv($scaled, $total);
            $remainders[$key] = $scaled % $total;
        }

        $missing = 100 - array_sum($floors);
        $position = array_flip(array_keys($this->points));
        $order = array_keys($this->points);

        usort($order, fn (string $left, string $right): int => [$remainders[$right], $position[$left]]
            <=> [$remainders[$left], $position[$right]]);

        foreach (array_slice($order, 0, $missing) as $key) {
            $floors[$key]++;
        }

        return $floors;
    }
}
