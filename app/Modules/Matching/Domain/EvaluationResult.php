<?php

namespace App\Modules\Matching\Domain;

/**
 * The deterministic outcome of evaluating one snapshot against one preset
 * configuration at one evaluation time. Components and reasons are always
 * computed, also for an ineligible listing, so every exclusion can be explained
 * by the same evidence as an inclusion.
 */
final readonly class EvaluationResult
{
    /**
     * @param  list<ScoreComponent>  $components  in PresetComponent order
     * @param  list<ScoreAdjustment>  $adjustments
     * @param  list<Reason>  $reasons  in rule order
     */
    public function __construct(
        public bool $eligible,
        public int $score,
        public array $components,
        public array $adjustments,
        public array $reasons,
        public string $matcherVersion,
        public string $rankingVersion,
    ) {}

    /**
     * @return list<Reason>
     */
    public function hardFailures(): array
    {
        return array_values(array_filter($this->reasons, static fn (Reason $reason): bool => $reason->isHardFailure()));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'matcherVersion' => $this->matcherVersion,
            'rankingVersion' => $this->rankingVersion,
            'eligible' => $this->eligible,
            'score' => $this->score,
            'components' => array_map(static fn (ScoreComponent $component): array => $component->toArray(), $this->components),
            'adjustments' => array_map(static fn (ScoreAdjustment $adjustment): array => $adjustment->toArray(), $this->adjustments),
            'reasons' => array_map(static fn (Reason $reason): array => $reason->toArray(), $this->reasons),
        ];
    }

    /**
     * The canonical serialisation: identical inputs give identical bytes.
     */
    public function canonicalJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
