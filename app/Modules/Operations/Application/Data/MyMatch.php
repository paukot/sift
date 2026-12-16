<?php

namespace App\Modules\Operations\Application\Data;

final readonly class MyMatch
{
    public function __construct(
        public string $clusterId,
        public string $title,
        public ?string $company,
        public int $score,
    ) {}
}
