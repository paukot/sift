<?php

namespace App\Modules\Deduplication\Application\Data;

/**
 * The cluster a listing belongs to and whether this call created it.
 */
final readonly class ClusterAssignment
{
    public function __construct(
        public string $clusterId,
        public bool $created,
    ) {}
}
