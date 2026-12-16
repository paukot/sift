<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * One qualifying feed cluster included in a scheduled hourly batch or daily digest.
 */
final readonly class DigestCandidate
{
    public function __construct(
        public string $clusterId,
        public string $presetName,
        public int $score,
        public string $title,
        public string $employerName,
        public ?int $salaryMaxMinor,
        public ?string $salaryCurrency,
        public ?string $salaryPeriod,
    ) {}
}
