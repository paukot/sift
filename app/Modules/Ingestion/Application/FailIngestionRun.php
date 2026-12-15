<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Sources\Application\RecordSourceHealth;
use App\Modules\Sources\Application\RecordSourceRunOutcome;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Sources\Domain\SourceHealth;
use Throwable;

/**
 * Called when the queue gives up on a poll job (all attempts used, timeout or
 * an unexpected exception). It records the error and fails the run unless the
 * run already reached a final status.
 */
final readonly class FailIngestionRun
{
    public function __construct(
        private IngestionRunRepository $runs,
        private RecordIngestionError $recordError,
        private CompleteIngestionRun $completeRun,
        private RecordSourceHealth $recordHealth,
        private RecordSourceRunOutcome $recordRunOutcome,
    ) {}

    public function __invoke(PollRequest $request, Throwable $error): void
    {
        $run = $this->runs->findByKey($request->idempotencyKey());

        if ($run === null || $run->status->isTerminal()) {
            return;
        }

        if ($error instanceof SourceFailure) {
            $this->recordError->fromFailure($run->id, $error);
        } else {
            $this->recordError->fromUnexpected($run->id, $error);
        }

        if (($this->completeRun)($run->id, IngestionRunStatus::Failed, $run->counts, ['reason' => 'job_failed'])) {
            ($this->recordHealth)($request->sourceCode, SourceHealth::Degraded);
            ($this->recordRunOutcome)($request->sourceCode, new RunOutcomeSignal(
                accessBlocked: false,
                failed: true,
                succeeded: false,
                cancelled: false,
                discoveredCount: $run->counts->discovered,
            ));
        }
    }
}
