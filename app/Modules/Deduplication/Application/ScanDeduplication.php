<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Data\DedupScanResult;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;

/**
 * Scans live listings with current snapshots in chunks to build blocking keys
 * and score cross-source candidates. Idempotent and safe to re-run.
 */
final readonly class ScanDeduplication
{
    public const DEFAULT_CHUNK_SIZE = 200;

    public function __construct(
        private SnapshotFactsReader $snapshots,
        private ScoreListingCandidates $scorer,
    ) {}

    public function __invoke(int $chunkSize = self::DEFAULT_CHUNK_SIZE): DedupScanResult
    {
        $chunkSize = max(1, $chunkSize);
        $scanned = 0;
        $stored = 0;
        $autoMerged = 0;
        $skippedBlocks = 0;

        foreach ($this->snapshots->currentFactsChunks($chunkSize) as $chunk) {
            foreach ($chunk as $facts) {
                $scanned++;
                $result = $this->scorer->forSnapshot($facts);
                $stored += $result->stored;
                $autoMerged += $result->autoMerged;
                $skippedBlocks += $result->skippedBlocks;
            }
        }

        return new DedupScanResult(
            listingsScanned: $scanned,
            candidatesStored: $stored,
            autoMerged: $autoMerged,
            skippedBlocks: $skippedBlocks,
        );
    }
}
