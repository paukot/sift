<?php

namespace App\Modules\Deduplication\Presentation\Console;

use App\Modules\Deduplication\Application\ReadDedupStatus;
use Illuminate\Console\Command;

final class DedupStatusCommand extends Command
{
    protected $signature = 'dedup:status';

    protected $description = 'Display deduplication cluster, candidate, override and blocking-key counts';

    public function handle(ReadDedupStatus $readStatus): int
    {
        $status = $readStatus();

        $this->line(sprintf(
            'Clusters: %d total, %d active, %d merged, %d multi-member',
            $status->clustersTotal,
            $status->clustersActive,
            $status->clustersMerged,
            $status->clustersMultiMember,
        ));
        $this->line(sprintf(
            'Candidates: %d open review, %d automatic, %d same, %d different, %d skipped',
            $status->openReviewCandidates,
            $status->automaticCandidates,
            $status->decidedSame,
            $status->decidedDifferent,
            $status->skippedCandidates,
        ));
        $this->line(sprintf(
            'Overrides: %d active | Blocking keys: %d',
            $status->activeOverrides,
            $status->blockingKeys,
        ));

        return self::SUCCESS;
    }
}
