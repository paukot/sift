<?php

namespace App\Modules\Matching\Domain;

use JsonException;

/**
 * The validated, canonical configuration of one preset version (docs/06,
 * section 2). It is built only by PresetConfigurationParser, so every instance
 * is already normalised: sets are lower-cased where they are codes, de-duplicated
 * and sorted, and defaults are filled in. Two documents that mean the same thing
 * therefore serialise to the same bytes and the same hash, whatever the key or
 * list order they were written in.
 *
 * `considerSalary` false leaves salary out of matching entirely: no salary
 * rule can fail or penalise a listing, and the salary weight goes to the other
 * components. The floors and the conversion are kept for re-enabling.
 * `salaryConversion` "period" compares hourly, daily and yearly pay as monthly
 * (SalaryPeriodConversion); "none" compares only like with like.
 */
final readonly class PresetConfiguration
{
    public const SALARY_CONVERSIONS = ['none', 'period'];

    /**
     * @param  list<string>  $roles  role taxonomy codes
     * @param  list<string>  $titleIncludeAny  title phrases, matched on word boundaries
     * @param  list<string>  $titleExcludeAny
     * @param  list<string>  $seniority  seniority taxonomy codes
     * @param  list<string>  $workModes  remote, hybrid or onsite
     * @param  list<string>  $countries  ISO 3166-1 alpha-2 codes
     * @param  list<string>  $contracts  contract taxonomy codes
     * @param  list<SalaryFloor>  $salaryFloors
     * @param  list<string>  $requiredLanguages
     * @param  list<string>  $employerAllow  when not empty, only these employers qualify
     * @param  list<string>  $employerBlock
     * @param  list<string>  $sourceAllowlist  source codes; empty means every source
     */
    public function __construct(
        public string $name,
        public array $roles,
        public array $titleIncludeAny,
        public array $titleExcludeAny,
        public PresetSkills $skills,
        public array $seniority,
        public array $workModes,
        public array $countries,
        public ?int $maxOfficeDaysPerWeek,
        public array $contracts,
        public array $salaryFloors,
        public array $requiredLanguages,
        public array $employerAllow,
        public array $employerBlock,
        public AgencyPolicy $agencyPolicy,
        public ?int $maxListingAgeDays,
        public array $sourceAllowlist,
        public UnknownPolicies $unknownPolicies,
        public PresetWeights $weights,
        public int $eligibilityThreshold,
        public int $notificationThreshold,
        public bool $considerSalary = true,
        public string $salaryConversion = 'none',
    ) {}

    /**
     * Whether salaries of other periods are converted to compare with a floor.
     */
    public function convertsSalaryPeriods(): bool
    {
        return $this->considerSalary && $this->salaryConversion === 'period';
    }

    /**
     * The conversion model in the identity of this preset's evaluations.
     */
    public function conversionVersion(): string
    {
        return $this->convertsSalaryPeriods() ? MatchingVersions::PERIOD_CONVERSION : MatchingVersions::CONVERSION;
    }

    /**
     * The canonical document. Key order is fixed here, not sorted at run time,
     * so the serialisation is stable by construction.
     *
     * @return array<string, mixed>
     */
    public function toCanonicalArray(): array
    {
        return [
            'schemaVersion' => MatchingVersions::CONFIGURATION_SCHEMA,
            'name' => $this->name,
            'roles' => $this->roles,
            'titleIncludeAny' => $this->titleIncludeAny,
            'titleExcludeAny' => $this->titleExcludeAny,
            'skills' => $this->skills->toArray(),
            'seniority' => $this->seniority,
            'workModes' => $this->workModes,
            'countries' => $this->countries,
            'maxOfficeDaysPerWeek' => $this->maxOfficeDaysPerWeek,
            'contracts' => $this->contracts,
            'considerSalary' => $this->considerSalary,
            'salaryConversion' => $this->salaryConversion,
            'salaryFloors' => array_map(static fn (SalaryFloor $floor): array => $floor->toArray(), $this->salaryFloors),
            'requiredLanguages' => $this->requiredLanguages,
            'employerAllow' => $this->employerAllow,
            'employerBlock' => $this->employerBlock,
            'agencyPolicy' => $this->agencyPolicy->value,
            'maxListingAgeDays' => $this->maxListingAgeDays,
            'sourceAllowlist' => $this->sourceAllowlist,
            'unknownPolicies' => $this->unknownPolicies->toArray(),
            'weights' => $this->weights->toArray(),
            'eligibilityThreshold' => $this->eligibilityThreshold,
            'notificationThreshold' => $this->notificationThreshold,
        ];
    }

    /**
     * @throws JsonException
     */
    public function canonicalJson(): string
    {
        return json_encode($this->toCanonicalArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The SHA-256 of the canonical document: the identity of the configuration
     * and one part of every evaluation's input hash (docs/06, section 6).
     */
    public function hash(): string
    {
        return hash('sha256', $this->canonicalJson());
    }
}
