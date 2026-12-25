<?php

namespace App\Modules\Listings\Application\Data;

final readonly class EmployerRef
{
    public function __construct(
        public string $id,
        public string $name,
        public string $normalizedName,
        public string $matchName,
    ) {}
}
