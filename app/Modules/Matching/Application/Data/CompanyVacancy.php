<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * One open vacancy of a company, with the user's score when a preset selects it.
 */
final readonly class CompanyVacancy
{
    /**
     * @param  list<string>  $cities  city codes
     */
    public function __construct(
        public string $clusterId,
        public string $title,
        public array $cities,
        public DateTimeImmutable $postedAt,
        public ?int $score,
    ) {}
}
