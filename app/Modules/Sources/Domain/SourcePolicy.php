<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;

/**
 * The effective policy of a source: one immutable version plus the source's
 * kill-switch state at the time it was read.
 */
final readonly class SourcePolicy
{
    public function __construct(
        public string $policyId,
        public string $sourceCode,
        public bool $sourceEnabled,
        public int $version,
        public DateTimeImmutable $effectiveFrom,
        public ?DateTimeImmutable $effectiveTo,
        public SourcePolicyTerms $terms,
        public ?CircuitSnapshot $circuit = null,
    ) {}

    public function circuitState(): CircuitSnapshot
    {
        return $this->circuit ?? CircuitSnapshot::closed();
    }
}
