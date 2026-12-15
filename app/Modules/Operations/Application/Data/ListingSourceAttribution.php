<?php

namespace App\Modules\Operations\Application\Data;

final readonly class ListingSourceAttribution
{
    public function __construct(
        public string $code,
        public string $name,
        public bool $showSourceName,
        public bool $linkBackRequired,
    ) {}
}
