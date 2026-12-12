<?php

namespace App\Modules\Ingestion\Presentation\Console;

use App\Modules\Ingestion\Application\DispatchPendingFetches;
use App\Shared\Observability\LogContext;
use Illuminate\Console\Command;

/**
 * Re-queues fetch jobs of activated tasks that lost theirs. Scheduled every
 * five minutes; sources outside their polling window are skipped.
 */
final class DispatchPendingFetchesCommand extends Command
{
    protected $signature = 'ingestion:dispatch-pending-fetches';

    protected $description = 'Queue fetch jobs again for pending detail-fetch tasks that have none';

    public function handle(DispatchPendingFetches $dispatch, LogContext $logContext): int
    {
        $queued = $dispatch($logContext->ensureCorrelationId());

        $this->components->info($queued === 0 ? 'No pending fetch needed a new job.' : 'Queued '.$queued.' fetch job(s).');

        return self::SUCCESS;
    }
}
