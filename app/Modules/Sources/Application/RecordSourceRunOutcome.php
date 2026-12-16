<?php

namespace App\Modules\Sources\Application;

use App\Modules\Notifications\Application\Contracts\SourceHealthNotificationEnqueuer;
use App\Modules\Notifications\Application\Data\SourceHealthTrigger;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\CircuitBreaker;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Sources\Domain\SourceHealth;
use App\Shared\Clock\Clock;
use Psr\Log\LoggerInterface;

/**
 * Updates the source's circuit breaker and health status from one finished run
 * (docs/09, section 5).
 */
final readonly class RecordSourceRunOutcome
{
    public function __construct(
        private SourceRepository $sources,
        private CircuitBreaker $breaker,
        private RecordSourceHealth $recordHealth,
        private Clock $clock,
        private LoggerInterface $logger,
        private ?SourceHealthNotificationEnqueuer $healthNotifications = null,
    ) {}

    public function __invoke(string $sourceCode, RunOutcomeSignal $signal): void
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $before = $this->sources->circuitOf($sourceCode);
        $after = $this->breaker->onRunOutcome($before, $signal, $now);

        $this->sources->saveCircuit($sourceCode, $after);

        if ($after->state === CircuitState::Open) {
            ($this->recordHealth)($sourceCode, SourceHealth::Incident);

            $event = $before->state === CircuitState::Open ? 'sources.circuit.reopened' : 'sources.circuit.opened';
            $this->logger->error($event, [
                'source_code' => $sourceCode,
                'reason' => $after->reason,
                'cooldown_seconds' => $after->cooldownSeconds,
            ]);

            if ($this->healthNotifications !== null) {
                $this->healthNotifications->enqueueCircuitOpened(new SourceHealthTrigger(
                    sourceCode: $sourceCode,
                    circuitState: $after->state->value,
                    reason: $after->reason ?? 'Sustained source failure',
                    consecutiveFailures: max($after->consecutiveFailedRuns, $after->consecutiveParseFailureRuns, $after->consecutiveEmptyRuns, 1),
                    cooldownSeconds: $after->cooldownSeconds,
                    requiresManualReset: $after->requiresManualReset(),
                ));
            }

            return;
        }

        if ($before->state !== CircuitState::Closed && $after->state === CircuitState::Closed) {
            $this->logger->info('sources.circuit.closed', ['source_code' => $sourceCode]);
        }
    }
}
