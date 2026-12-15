<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * Everything the evaluator reads about one listing snapshot, as plain values
 * (docs/06, section 6). The caller builds it from the stored snapshot; the
 * evaluator never reads the database, the clock or the taxonomy. `null` means
 * unknown, never absent-and-fine: every unknown is handled by a preset policy.
 */
final readonly class EvaluationInput
{
    /**
     * @param  list<InputLocation>  $locations
     * @param  list<string>  $contractCodes
     * @param  list<InputSalary>  $salaries
     * @param  list<InputTerm>  $terms  technology terms
     * @param  list<string>  $languageCodes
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
    ) {}
}
