<?php

namespace App\Modules\Ingestion\Presentation\Console;

use App\Modules\Ingestion\Application\DispatchDueSourcePolls;
use App\Shared\Observability\LogContext;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

/**
 * Scheduler entry point, run every minute. It dispatches a poll for each
 * source that is due; the decision lives in DispatchDueSourcePolls.
 */
final class ScheduleSourcePollsCommand extends Command
{
    protected $signature = 'sources:schedule';

    protected $description = 'Dispatch a poll job for every enabled, approved source that is due';

    public function handle(DispatchDueSourcePolls $dispatchDue, LogContext $logContext, LoggerInterface $logger): int
    {
        $correlationId = $logContext->ensureCorrelationId();

        $dispatched = $dispatchDue($correlationId);

        $logger->info('scheduler.sources.dispatched', ['dispatched' => $dispatched, 'count' => count($dispatched)]);
        $this->components->info(count($dispatched) === 0
            ? 'No source is due.'
            : 'Dispatched polls for: '.implode(', ', $dispatched));

        return self::SUCCESS;
    }
}
