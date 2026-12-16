<?php

namespace App\Modules\Operations\Application;

use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\ResetSourceCircuit;
use Psr\Log\LoggerInterface;

/**
 * Admin action: reset a source's tripped circuit breaker back to closed.
 */
final readonly class ResetCircuitBreaker
{
    public function __construct(
        private SourceCatalog $catalog,
        private ResetSourceCircuit $resetCircuit,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SourceNotFound
     */
    public function __invoke(string $sourceCode): void
    {
        $this->catalog->find($sourceCode) ?? throw SourceNotFound::withCode($sourceCode);

        ($this->resetCircuit)($sourceCode);

        $this->logger->info('operations.source.circuit_reset', ['source_code' => $sourceCode]);
    }
}
