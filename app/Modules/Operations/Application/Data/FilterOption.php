<?php

namespace App\Modules\Operations\Application\Data;

final readonly class FilterOption
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}
}
