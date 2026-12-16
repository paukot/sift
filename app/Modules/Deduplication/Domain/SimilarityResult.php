<?php

namespace App\Modules\Deduplication\Domain;

final readonly class SimilarityResult
{
    /** The match kind of a pair merged on identity rather than on score. */
    public const STRONG_IDENTITY = 'strong_identity';

    /**
     * @param  list<SimilaritySignal>  $signals
     */
    public function __construct(
        public string $ruleVersion,
        public int $score,
        public CandidateDecision $decision,
        public EmployerCompatibility $employerCompatibility,
        public bool $agencyCapped,
        public array $signals,
        public ?string $matchKind = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ruleVersion' => $this->ruleVersion,
            'score' => $this->score,
            'decision' => $this->decision->value,
            'matchKind' => $this->matchKind,
            'employerCompatibility' => $this->employerCompatibility->value,
            'employerCompatible' => $this->employerCompatibility->isCompatible(),
            'agencyCapped' => $this->agencyCapped,
            'signals' => array_map(
                static fn (SimilaritySignal $signal): array => $signal->toArray(),
                $this->signals,
            ),
        ];
    }

    /**
     * Canonical deterministic JSON: identical inputs yield identical bytes.
     */
    public function canonicalJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
