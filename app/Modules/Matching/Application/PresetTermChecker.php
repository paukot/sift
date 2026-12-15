<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Checks that every canonical code a preset refers to exists in the active
 * taxonomy. A code that does not exist could never match, so the preset would
 * silently select nothing for that rule; it is rejected instead, naming the
 * field. Languages are not taxonomy terms yet and are only checked for shape
 * by the parser.
 */
final readonly class PresetTermChecker
{
    public function __construct(private TaxonomyTermLookup $terms) {}

    /**
     * @throws InvalidPresetConfiguration
     */
    public function assertKnown(PresetConfiguration $configuration): void
    {
        $violations = [];

        $this->check($violations, TaxonomyType::Role, 'roles', $configuration->roles);
        $this->check($violations, TaxonomyType::Seniority, 'seniority', $configuration->seniority);
        $this->check($violations, TaxonomyType::Contract, 'contracts', $configuration->contracts);

        foreach ([
            'requiredAny' => $configuration->skills->requiredAny,
            'requiredAll' => $configuration->skills->requiredAll,
            'preferred' => $configuration->skills->preferred,
            'neutral' => $configuration->skills->neutral,
            'excludedRequiredSkills' => $configuration->skills->excludedRequiredSkills,
        ] as $group => $codes) {
            $this->check($violations, TaxonomyType::Technology, "skills.{$group}", $codes);
        }

        foreach ($configuration->salaryFloors as $index => $floor) {
            $this->check($violations, TaxonomyType::Contract, "salaryFloors.{$index}.contract", [$floor->contract]);
        }

        if ($violations !== []) {
            throw InvalidPresetConfiguration::because($violations);
        }
    }

    /**
     * @param  array<string, list<string>>  $violations
     * @param  list<string>  $codes
     */
    private function check(array &$violations, TaxonomyType $type, string $path, array $codes): void
    {
        if ($codes === []) {
            return;
        }

        $known = $this->terms->termIds($type, $codes);

        foreach ($codes as $code) {
            if (! isset($known[$code])) {
                $violations[$path][] = "{$code} is not a known {$type->value} term";
            }
        }
    }
}
