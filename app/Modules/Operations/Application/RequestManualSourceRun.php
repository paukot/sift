<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Ingestion\Application\StartManualSourcePoll;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Shared\Clock\Clock;
use App\Shared\Observability\LogContext;
use Psr\Log\LoggerInterface;

/**
 * The owner's "Run now". A poll is queued only when the policy gate allows the
 * source as a whole and an adapter exists; the poll job checks the policy again
 * when it runs, so a change in between still wins.
 */
final readonly class RequestManualSourceRun
{
    /** Matches the unique lock of the poll job (PollSource), in seconds. */
    private const ACTIVE_RUN_WINDOW_SECONDS = 1800;

    public function __construct(
        private SourceCatalog $catalog,
        private SourceActionGuard $guard,
        private StartManualSourcePoll $manualPoll,
        private IngestionRunReader $runs,
        private Clock $clock,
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

        if ($this->hasPollInProgress($source->id)) {
            throw new SourceActionRefused('No run was queued for '.$source->name.'. A poll for this source is already queued or running; wait for it to finish.');
        }

        $this->manualPoll->queue($sourceCode, $this->logContext->ensureCorrelationId());
        $this->logger->info('operations.source.manual_run_requested', ['source_code' => $sourceCode]);
    }

    /**
     * The poll job is unique per source for ACTIVE_RUN_WINDOW_SECONDS, so a
     * second job would be dropped without a trace. A run still queued or
     * running inside that window is the visible sign of such a job. An older
     * unfinished run is a leftover and does not block the owner.
     */
    private function hasPollInProgress(string $sourceId): bool
    {
        $latest = ($this->runs->activityBySource([$sourceId])[$sourceId] ?? SourceRunActivity::none())->lastAttempted;

        if ($latest === null || $latest->status->isTerminal()) {
            return false;
        }

        return $latest->createdAt->getTimestamp() > $this->clock->now()->getTimestamp() - self::ACTIVE_RUN_WINDOW_SECONDS;
    }
}
