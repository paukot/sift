<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Summaries\Application\Contracts\AiUsageLedger;
use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\Data\SummaryJob;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Domain\AiBudget;
use App\Modules\Summaries\Domain\InvalidSummaryOutput;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Domain\SummaryOutputValidator;
use App\Modules\Summaries\Domain\SummaryUnavailable;
use App\Shared\Clock\Clock;
use Closure;
use Psr\Log\LoggerInterface;

/**
 * Runs one summary work item: re-check the gate, reuse a cached answer, take
 * budget, call the provider, validate, store (docs/07, section 3). Every
 * outcome is written to the item; nothing here throws back into the queue, and
 * no log line carries input or output text.
 */
final readonly class GenerateSummary
{
    private const RETRY_DELAYS = [60, 300, 1800];

    /**
     * @param  Closure(): SummaryProvider  $provider  built only when a call is really made
     */
    public function __construct(
        private SummaryRepository $summaries,
        private GateSummary $gate,
        private AiUsageLedger $ledger,
        private AiBudget $budget,
        private SummaryOutputValidator $validator,
        private Closure $provider,
        private Clock $clock,
        private LoggerInterface $logger,
        private int $maxAttempts,
        private int $maxOutputTokens,
    ) {}

    public function __invoke(string $jobId): void
    {
        $job = $this->summaries->claim($jobId);

        if ($job === null) {
            return;
        }

        $subject = ($this->gate)($job->listingId);

        if ($subject->request === null || $subject->snapshotId !== $job->snapshotId || $subject->request->inputHash() !== $job->inputHash) {
            // Permission or input changed since the request. Dropping the item
            // lets it be requested again for whatever is true now.
            $this->summaries->delete($job->id);
            $this->logger->info('ai.summary.discarded', ['job_id' => $job->id, 'reason' => $subject->blocker->value ?? 'input_changed']);

            return;
        }

        if ($this->summaries->succeedFromCache($job->id, $job->cacheKey)) {
            return;
        }

        $this->call($job, $subject->request);
    }

    private function call(SummaryJob $job, SummaryRequest $request): void
    {
        $startedAt = $this->clock->now()->toDateTimeImmutable();
        // About four characters per token; the reported figure replaces this.
        $estimatedInput = intdiv(mb_strlen(SummaryContract::prompt()) + mb_strlen($request->text()) + 3, 4);
        $estimatedCost = $this->budget->cost($estimatedInput, $this->maxOutputTokens);

        if (! $this->ledger->reserve($startedAt, $this->budget, $estimatedInput, $estimatedCost)) {
            $this->summaries->retryLater($job->id, 'budget_exhausted', $this->clock->now()->addDay()->startOfDay()->toDateTimeImmutable(), countAttempt: false);

            return;
        }

        try {
            $result = ($this->provider)()->summarize($request);
        } catch (SummaryUnavailable $unavailable) {
            $this->unavailable($job, $unavailable);

            return;
        }

        $cost = $this->budget->cost($result->inputTokens, $result->outputTokens);
        $this->ledger->settle($startedAt, $result->inputTokens - $estimatedInput, $result->outputTokens, $cost - $estimatedCost);

        try {
            $output = $this->validator->validate($result->output, SummaryContract::schema(), $request->evidenceIds());
        } catch (InvalidSummaryOutput $invalid) {
            $this->summaries->fail($job->id, 'invalid_output');
            $this->logger->warning('ai.summary.invalid_output', ['job_id' => $job->id, 'model' => $result->model, 'violation' => $invalid->getMessage()]);

            return;
        }

        $this->summaries->succeed($job->id, $output, $result, $cost);
    }

    private function unavailable(SummaryJob $job, SummaryUnavailable $unavailable): void
    {
        $this->logger->warning('ai.summary.provider_unavailable', ['job_id' => $job->id, 'retryable' => $unavailable->retryable]);

        if (! $unavailable->retryable || $job->attempts >= $this->maxAttempts) {
            $this->summaries->fail($job->id, 'provider_unavailable');

            return;
        }

        $delay = $unavailable->retryAfterSeconds ?? self::RETRY_DELAYS[min($job->attempts, count(self::RETRY_DELAYS)) - 1];

        $this->summaries->retryLater($job->id, 'provider_unavailable', $this->clock->now()->addSeconds(min(3600, max(1, $delay)))->toDateTimeImmutable());
    }
}
