<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\PollDispatcher;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\Data\RunSummary;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Domain\SourceNotPollable;
use App\Shared\Observability\CorrelationId;
use Illuminate\Support\Str;

/**
 * The owner's manual poll. Each call has its own slot, so it always gets its
 * own run. The source policy still decides whether any request is made.
 */
final readonly class StartManualSourcePoll
{
    public function __construct(
        private PollDispatcher $dispatcher,
        private IngestionRunRepository $runs,
    ) {}

    /**
     * Queue the poll on the `poll` queue. With `$ignorePollingWindow` the run
     * may contact the source outside its polling window.
     */
    public function queue(string $sourceCode, CorrelationId $correlationId, bool $ignorePollingWindow = false): PollRequest
    {
        $request = $ignorePollingWindow
            ? new PollRequest($sourceCode, RunSlot::forced((string) Str::uuid()), $correlationId)
            : $this->request($sourceCode, $correlationId);
        $this->dispatcher->dispatch($request);

        return $request;
    }

    /**
     * Run the poll in this process and report the run it left behind.
     *
     * @throws SourceNotPollable
     */
    public function runNow(string $sourceCode, CorrelationId $correlationId): ?RunSummary
    {
        $request = $this->request($sourceCode, $correlationId);
        $this->dispatcher->dispatchNow($request);

        $run = $this->runs->findByKey($request->idempotencyKey());

        return $run === null ? null : RunSummary::fromRun($run);
    }

    private function request(string $sourceCode, CorrelationId $correlationId): PollRequest
    {
        return new PollRequest($sourceCode, RunSlot::manual((string) Str::uuid()), $correlationId);
    }
}
