<?php

namespace App\Modules\Matching\Application\Data;

/**
 * One choice of a feed filter.
 */
final readonly class FilterOption
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}
}
