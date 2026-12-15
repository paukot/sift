<?php

namespace App\Modules\Deduplication\Application\Data;

/**
 * What a backfill did: listings given a cluster, and listings left alone
 * because they have no current snapshot to build a cluster from.
 */
final readonly class BackfillResult
{
    public function __construct(
        public int $assigned,
        public int $skipped,
    ) {}
}
