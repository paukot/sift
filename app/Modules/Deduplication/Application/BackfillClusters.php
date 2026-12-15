<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Data\BackfillResult;

/**
 * Gives every listing that has no cluster yet a cluster of its own, in chunks.
 * It is safe to run again: a listing that already has a cluster is not in the
 * chunks, and AssignListingToCluster does nothing for it anyway.
 */
final readonly class BackfillClusters
{
    public const CHUNK_SIZE = 200;

    public function __construct(
        private ClusterRepository $clusters,
        private AssignListingToCluster $assign,
    ) {}

    public function __invoke(): BackfillResult
    {
        $assigned = 0;
        $skipped = 0;

        foreach ($this->clusters->unclusteredListingIdChunks(self::CHUNK_SIZE) as $chunk) {
            foreach ($chunk as $listingId) {
                $assignment = ($this->assign)($listingId);

                if ($assignment === null) {
                    $skipped++;
                } elseif ($assignment->created) {
                    $assigned++;
                }
            }
        }

        return new BackfillResult($assigned, $skipped);
    }
}
