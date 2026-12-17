<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * Everything the evaluator reads about one listing snapshot, as plain values
 * (docs/06, section 6). The caller builds it from the stored snapshot; the
 * evaluator never reads the database, the clock or the taxonomy. `null` means
 * unknown, never absent-and-fine: every unknown is handled by a preset policy.
 * `seniorityCodes` and `workModes` hold every level and mode the listing
 * offers; `seniorityCode` (lowest) and `workMode` (most remote) are the
 * primary ones.
 */
final readonly class EvaluationInput
{
    /**
     * @param  list<InputLocation>  $locations
     * @param  list<string>  $contractCodes
     * @param  list<InputSalary>  $salaries
     * @param  list<InputTerm>  $terms  technology terms
     * @param  list<string>  $languageCodes
     * @param  list<string>  $seniorityCodes
     * @param  list<string>  $workModes
     */
    public function __construct(
        public string $sourceCode,
        public string $title,
        public ?string $roleCode,
        public ?string $seniorityCode,
        public ?string $workMode,
        public ?int $officeDaysPerWeek,
        public array $locations,
        public array $contractCodes,
        public array $salaries,
        public array $terms,
        public array $languageCodes,
        public ?string $employerName,
        public ?bool $isAgency,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public array $seniorityCodes = [],
        public array $workModes = [],
    ) {}

    /**
     * Every seniority level, the primary one first when the list omits it.
     *
     * @return list<string>
     */
    public function allSeniorityCodes(): array
    {
        return $this->withPrimary($this->seniorityCodes, $this->seniorityCode);
    }

    /**
     * Every work mode, the primary one first when the list omits it.
     *
     * @return list<string>
     */
    public function allWorkModes(): array
    {
        return $this->withPrimary($this->workModes, $this->workMode);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function withPrimary(array $values, ?string $primary): array
    {
        if ($primary !== null && ! in_array($primary, $values, true)) {
            array_unshift($values, $primary);
        }

        return array_values(array_unique($values));
    }
}
