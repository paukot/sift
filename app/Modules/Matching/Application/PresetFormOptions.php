<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Domain\AgencyPolicy;
use App\Modules\Matching\Domain\PresetComponent;
use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Domain\SalaryFloor;
use App\Modules\Matching\Domain\UnknownPolicies;
use App\Modules\Matching\Domain\UnknownPolicy;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;

/**
 * The closed sets of values the preset form offers. They come from the same
 * definitions the parser validates against, so the form cannot drift from it.
 */
final readonly class PresetFormOptions
{
    public function __construct(private SourceCatalog $sources) {}

    /**
     * @return array{
     *     workModes: list<string>,
     *     agencyPolicies: list<string>,
     *     unknownPolicies: list<string>,
     *     unknownFields: list<string>,
     *     salaryPeriods: list<string>,
     *     taxBases: list<string>,
     *     salaryConversions: list<string>,
     *     weightComponents: list<array{key: string, defaultWeight: int}>,
     *     sources: list<array{code: string, name: string}>
     * }
     */
    public function __invoke(): array
    {
        return [
            'workModes' => PresetConfigurationParser::WORK_MODES,
            'agencyPolicies' => array_map(static fn (AgencyPolicy $policy): string => $policy->value, AgencyPolicy::cases()),
            'unknownPolicies' => array_map(static fn (UnknownPolicy $policy): string => $policy->value, UnknownPolicy::cases()),
            'unknownFields' => UnknownPolicies::FIELDS,
            'salaryPeriods' => SalaryFloor::PERIODS,
            'taxBases' => SalaryFloor::TAX_BASES,
            'salaryConversions' => PresetConfiguration::SALARY_CONVERSIONS,
            'weightComponents' => array_map(static fn (PresetComponent $component): array => ['key' => $component->value, 'defaultWeight' => $component->defaultWeight()], PresetComponent::cases()),
            'sources' => array_map(static fn (SourceOverview $source): array => ['code' => $source->code, 'name' => $source->name], $this->sources->all()),
        ];
    }
}
