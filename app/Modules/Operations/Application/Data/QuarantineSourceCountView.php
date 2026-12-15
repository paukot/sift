<?php

namespace App\Modules\Operations\Application\Data;

final readonly class QuarantineSourceCountView
{
    public function __construct(
        public string $code,
        public string $name,
        public int $openCount,
    ) {}
}
