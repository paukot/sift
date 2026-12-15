<?php

namespace App\Modules\Sources\Application\Data;

use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\SourcePolicy;

/**
 * Read model of a registered source with its effective policy version, for
 * modules that show or judge sources (the operations pages).
 */
final readonly class SourceOverview
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public string $baseUrl,
        public bool $enabled,
        public SourceHealth $health,
        public ?SourcePolicy $policy,
        public ?CircuitSnapshot $circuit = null,
    ) {}

    public function circuitState(): CircuitSnapshot
    {
        return $this->circuit ?? CircuitSnapshot::closed();
    }
}
