<?php

namespace App\Modules\Matching\Domain;

/**
 * One explicit policy per material field that a listing may leave unknown
 * (docs/06, section 4). Every field is required in a preset: there is no
 * implicit default that could hide a silent match.
 */
final readonly class UnknownPolicies
{
    /** The fields that carry a policy, in canonical order. */
    public const FIELDS = ['salary', 'seniority', 'workMode', 'contract', 'location'];

    public function __construct(
        public UnknownPolicy $salary,
        public UnknownPolicy $seniority,
        public UnknownPolicy $workMode,
        public UnknownPolicy $contract,
        public UnknownPolicy $location,
    ) {}

    /**
     * @return array{salary: string, seniority: string, workMode: string, contract: string, location: string}
     */
    public function toArray(): array
    {
        return [
            'salary' => $this->salary->value,
            'seniority' => $this->seniority->value,
            'workMode' => $this->workMode->value,
            'contract' => $this->contract->value,
            'location' => $this->location->value,
        ];
    }
}
