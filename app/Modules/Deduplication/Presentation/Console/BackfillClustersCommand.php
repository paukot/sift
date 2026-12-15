<?php

namespace App\Modules\Deduplication\Presentation\Console;

use App\Modules\Deduplication\Application\BackfillClusters;
use Illuminate\Console\Command;

/**
 * Gives every listing without a cluster a cluster of its own. Safe to run
 * again: listings that already have one are not touched.
 */
final class BackfillClustersCommand extends Command
{
    protected $signature = 'clusters:backfill';

    protected $description = 'Assign a cluster to every source listing that has none';

    public function handle(BackfillClusters $backfill): int
    {
        $result = $backfill();

        $this->info("Assigned {$result->assigned} listing(s) to new clusters; skipped {$result->skipped} without a current snapshot.");

        return self::SUCCESS;
    }
}
