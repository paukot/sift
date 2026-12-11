<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\StartManualSourcePoll;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Shared\Observability\LogContext;
use Psr\Log\LoggerInterface;

/**
 * The owner's "Run now". A poll is queued only when the policy gate allows the
 * source as a whole and an adapter exists; the poll job checks the policy again
 * when it runs, so a change in between still wins.
 */
final readonly class RequestManualSourceRun
{
    public function __construct(
        private SourceCatalog $catalog,
        private SourceActionGuard $guard,
        private StartManualSourcePoll $manualPoll,
        private LogContext $logContext,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SourceNotFound
     * @throws SourceActionRefused
     */
    public function __invoke(string $sourceCode): void
    {
        $source = $this->catalog->find($sourceCode) ?? throw SourceNotFound::withCode($sourceCode);

        $reason = $this->guard->runBlockedReason($source);

        if ($reason !== null) {
            throw new SourceActionRefused('No run was queued for '.$source->name.'. '.$reason);
        }

        $this->manualPoll->queue($sourceCode, $this->logContext->ensureCorrelationId());
        $this->logger->info('operations.source.manual_run_requested', ['source_code' => $sourceCode]);
    }
}
