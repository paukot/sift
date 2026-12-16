<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\CircuitBreaker;
use App\Modules\Sources\Domain\SourceHealth;
use Psr\Log\LoggerInterface;

/**
 * Admin recovery action: resets a source's circuit breaker to closed and
 * clears any circuit-triggered Incident state.
 */
final readonly class ResetSourceCircuit
{
    public function __construct(
        private SourceRepository $sources,
        private CircuitBreaker $breaker,
        private RecordSourceHealth $recordHealth,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(string $sourceCode): void
    {
        $current = $this->sources->circuitOf($sourceCode);
        $this->sources->saveCircuit($sourceCode, $this->breaker->reset($current));

        if ($this->sources->healthOf($sourceCode) === SourceHealth::Incident) {
            ($this->recordHealth)($sourceCode, SourceHealth::Unknown);
        }

        $this->logger->info('sources.circuit.reset', [
            'source_code' => $sourceCode,
            'previous_state' => $current->state->value,
            'previous_reason' => $current->reason,
        ]);
    }
}
