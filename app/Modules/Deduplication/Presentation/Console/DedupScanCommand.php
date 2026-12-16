<?php

namespace App\Modules\Deduplication\Presentation\Console;

use App\Modules\Deduplication\Application\ScanDeduplication;
use Illuminate\Console\Command;

/**
 * Indexes blocking keys and scores cross-source deduplication candidates across
 * live listings. Safe and idempotent to run repeatedly.
 */
final class DedupScanCommand extends Command
{
    protected $signature = 'dedup:scan {--chunk=200 : Number of listings per batch}';

    protected $description = 'Build blocking keys and score cross-source deduplication candidates';

    public function handle(ScanDeduplication $scan): int
    {
        $chunkOption = $this->option('chunk');
        $chunkSize = is_numeric($chunkOption) ? max(1, (int) $chunkOption) : ScanDeduplication::DEFAULT_CHUNK_SIZE;

        $result = $scan($chunkSize);

        $this->info(sprintf(
            'Scanned %d listing(s): stored %d candidate(s), auto-merged %d, skipped %d oversized block(s).',
            $result->listingsScanned,
            $result->candidatesStored,
            $result->autoMerged,
            $result->skippedBlocks,
        ));

        return self::SUCCESS;
    }
}
