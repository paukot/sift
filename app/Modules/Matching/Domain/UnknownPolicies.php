<?php

namespace App\Modules\Matching\Domain;

/**
 * One explicit policy per material field that a listing may leave unknown
 * (docs/06, section 4). Every field is required in a schema 2 preset: there is
 * no implicit default that could hide a silent match.
 *
 * `officeFrequency` decides a hybrid listing whose office days a week are
 * unknown. It arrived with configuration schema 2; a schema 1 document, which
 * could not state it, is upgraded on parse to `penalize`
 * (`PresetConfigurationParser::LEGACY_OFFICE_FREQUENCY`). That explicit
 * upgrade rule is the only default.
 */
final readonly class UnknownPolicies
{
    /** The fields that carry a policy, in canonical order. */
    public const FIELDS = ['salary', 'seniority', 'workMode', 'contract', 'location', 'officeFrequency'];

    public function __construct(
        public UnknownPolicy $salary,
        public UnknownPolicy $seniority,
        public UnknownPolicy $workMode,
        public UnknownPolicy $contract,
        public UnknownPolicy $location,
        public UnknownPolicy $officeFrequency,
    ) {}

    /**
     * @return array{salary: string, seniority: string, workMode: string, contract: string, location: string, officeFrequency: string}
     */
    public function toArray(): array
    {
        return [
            'salary' => $this->salary->value,
            'seniority' => $this->seniority->value,
            'workMode' => $this->workMode->value,
            'contract' => $this->contract->value,
            'location' => $this->location->value,
            'officeFrequency' => $this->officeFrequency->value,
        ];
    }
}
