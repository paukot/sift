<?php

namespace App\Modules\Matching\Domain;

/**
 * One line of a match explanation: a stable code, what it did, the component it
 * concerns and the evidence (exact canonical terms and values) behind it.
 * Evidence holds only scalars and lists of scalars with a fixed key order, so a
 * result serialises to the same bytes every time.
 */
final readonly class Reason
{
    /**
     * @param  array<string, scalar|list<scalar>|null>  $evidence
     */
    public function __construct(
        public ReasonCode $code,
        public ReasonSeverity $severity,
        public ?PresetComponent $component = null,
        public array $evidence = [],
    ) {}

    public function isHardFailure(): bool
    {
        return $this->severity === ReasonSeverity::HardFailure;
    }

    /**
     * @return array{code: string, severity: string, component: string|null, evidence: array<string, scalar|list<scalar>|null>}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code->value,
            'severity' => $this->severity->value,
            'component' => $this->component?->value,
            'evidence' => $this->evidence,
        ];
    }
}
