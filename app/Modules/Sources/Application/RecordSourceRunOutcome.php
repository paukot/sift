<?php

namespace App\Modules\Sources\Application;

use App\Modules\Notifications\Application\Contracts\SourceHealthNotificationEnqueuer;
use App\Modules\Notifications\Application\Data\SourceHealthTrigger;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\CircuitBreaker;
use App\Modules\Sources\Domain\CircuitBreakerConfig;
use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Sources\Domain\SourceHealth;
use App\Shared\Clock\Clock;
use Psr\Log\LoggerInterface;

/**
 * Updates the source's circuit breaker and health status from one finished run.
 *
 * A short pause is only `Degraded` and stays quiet: boards are briefly down
 * all the time. The source becomes an `Incident`, and one alert is sent, when
 * the failures are sustained (`alertAfterConsecutiveFailures` in a row) or the
 * source refused access. When such an incident ends, one recovery notice
 * follows.
 */
final readonly class RecordSourceRunOutcome
{
    public function __construct(
        private SourceRepository $sources,
        private CircuitBreaker $breaker,
        private CircuitBreakerConfig $config,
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
            ($this->recordHealth)($sourceCode, $this->isSustained($after) ? SourceHealth::Incident : SourceHealth::Degraded);

            if ($after == $before) {
                return;
            }

            $event = $before->state === CircuitState::Open ? 'sources.circuit.reopened' : 'sources.circuit.opened';
            $this->logger->error($event, [
                'source_code' => $sourceCode,
                'reason' => $after->reason,
                'cooldown_seconds' => $after->cooldownSeconds,
                'failure_streak' => $after->failureStreak(),
            ]);

            if ($this->healthNotifications !== null && $this->isSustained($after) && ! $this->isSustained($before)) {
                $this->healthNotifications->enqueueCircuitOpened(new SourceHealthTrigger(
                    sourceCode: $sourceCode,
                    circuitState: $after->state->value,
                    reason: $after->reason ?? 'Sustained source failure',
                    consecutiveFailures: max($after->failureStreak(), 1),
                    cooldownSeconds: $after->cooldownSeconds,
                ));
            }

            return;
        }

        if ($before->state !== CircuitState::Closed && $after->state === CircuitState::Closed) {
            $this->logger->info('sources.circuit.closed', ['source_code' => $sourceCode]);

            if ($this->healthNotifications !== null && $this->isSustained($before)) {
                $this->healthNotifications->enqueueRecovered($sourceCode);
            }
        }
    }

    /**
     * Whether a paused source is worth an alert: it refused access, or it has
     * failed often enough in a row not to be a blip.
     */
    private function isSustained(CircuitSnapshot $circuit): bool
    {
        if ($circuit->state !== CircuitState::Open) {
            return false;
        }

        return $circuit->reason === CircuitBreaker::REASON_ACCESS_BLOCKED
            || $circuit->failureStreak() >= $this->config->alertAfterConsecutiveFailures;
    }
}
