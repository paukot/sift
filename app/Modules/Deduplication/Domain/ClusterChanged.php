<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Dispatched after commit when a cluster is created or its representative,
 * status or last-active time changes. It carries ids only; read models rebuild
 * from the stored cluster.
 */
final readonly class ClusterChanged
{
    public function __construct(
        public string $clusterId,
        public ClusterChangeReason $reason,
    ) {}
}
