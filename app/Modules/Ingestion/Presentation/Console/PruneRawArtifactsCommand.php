<?php

namespace App\Modules\Ingestion\Presentation\Console;

use App\Modules\Ingestion\Application\Contracts\RawArtifactStore;
use App\Shared\Clock\Clock;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

/**
 * Deletes expired raw response artifacts and marks their metadata rows deleted.
 */
final class PruneRawArtifactsCommand extends Command
{
    protected $signature = 'ingestion:prune-raw';

    protected $description = 'Prune expired raw source artifacts according to policy retention';

    public function handle(RawArtifactStore $store, Clock $clock, LoggerInterface $logger): int
    {
        $pruned = $store->pruneExpired($clock->now()->toDateTimeImmutable());

        $logger->info('ingestion.raw_artifacts.pruned', ['pruned' => $pruned]);
        $this->info("Pruned {$pruned} expired raw artifact(s).");

        return self::SUCCESS;
    }
}
