<?php

namespace App\Modules\Summaries\Infrastructure\Jobs;

use App\Modules\Summaries\Application\GenerateSummary;
use App\Shared\Queue\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Runs one summary work item on the `ai` queue, away from ingestion and
 * notifications. The payload is the item id alone. Retries are driven by the
 * stored item, and claiming it makes a duplicate delivery harmless.
 */
#[Timeout(70)]
#[Tries(1)]
final class GenerateSummaryJob implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly string $summaryJobId)
    {
        $this->onQueue(QueueName::Ai->value);
    }

    public function handle(GenerateSummary $generate): void
    {
        $generate($this->summaryJobId);
    }
}
