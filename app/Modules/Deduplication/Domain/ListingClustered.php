<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Dispatched after commit when a listing joins a cluster. Consumers that keep
 * a cluster pointer (evaluations) follow it; nothing else changes.
 */
final readonly class ListingClustered
{
    public function __construct(
        public string $listingId,
        public string $clusterId,
        public ?string $previousClusterId,
    ) {}
}
