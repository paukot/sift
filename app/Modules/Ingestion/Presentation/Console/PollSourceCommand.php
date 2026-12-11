<?php

namespace App\Modules\Ingestion\Presentation\Console;

use App\Modules\Ingestion\Application\StartManualSourcePoll;
use App\Shared\Observability\LogContext;
use DomainException;
use Illuminate\Console\Command;

/**
 * Starts one manual poll of a source. Without --now the poll is queued on the
 * `poll` queue; with --now it runs in this process through the same job, which
 * is how the owner checks a source without a worker.
 */
final class PollSourceCommand extends Command
{
    protected $signature = 'sources:poll {code : The source code, for example fake_source} {--now : Run the poll in this process instead of queueing it}';

    protected $description = 'Start a manual poll of one source (the source policy still decides whether any request is made)';

    public function handle(StartManualSourcePoll $manualPoll, LogContext $logContext): int
    {
        $code = (string) $this->argument('code');

        if (preg_match('/^[a-z0-9_]{1,64}$/', $code) !== 1) {
            $this->components->error('A source code has lowercase letters, digits and underscores only.');

            return self::INVALID;
        }

        $correlationId = $logContext->ensureCorrelationId();

        if (! $this->option('now')) {
            $manualPoll->queue($code, $correlationId);
            $this->components->info("Poll of {$code} queued on the poll queue (correlation ID {$correlationId->value}).");

            return self::SUCCESS;
        }

        try {
            $summary = $manualPoll->runNow($code, $correlationId);
        } catch (DomainException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($summary === null) {
            $this->components->error('The poll ended without a run record.');

            return self::FAILURE;
        }

        $this->table(
            ['Run', 'Status', 'Requests', 'Discovered', 'Errors'],
            [[$summary->runId, $summary->status, $summary->requests, $summary->discovered, $summary->errors]],
        );

        if (! $summary->successful) {
            $note = $summary->status === 'queued'
                ? 'A retryable failure left the run queued. A run in this process cannot be retried; run the poll again later or queue it for a worker.'
                : "The run ended {$summary->status}; see its recorded errors.";

            $this->components->warn($note);
        }

        return $summary->successful ? self::SUCCESS : self::FAILURE;
    }
}
