<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\FeedCursor;
use DateTimeImmutable;

/**
 * One row of the personal feed as the query returns it.
 */
final readonly class FeedItem
{
    /**
     * @param  list<string>  $sourceCodes
     * @param  list<string>  $technologies
     * @param  list<string>  $seniorityCodes  every level the vacancy is open to (seniorityCode is the lowest)
     * @param  list<string>  $workModes  every work mode offered (workMode is the most remote)
     * @param  list<string>  $cities
     * @param  int  $postings  how many matching postings this row stands for, itself included; more than one only in a grouped feed
     */
    public function __construct(
        public string $clusterId,
        public string $representativeListingId,
        public string $representativeSnapshotId,
        public string $bestEvaluationId,
        public string $presetId,
        public string $presetName,
        public int $score,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public ?DateTimeImmutable $materialChangeAt,
        public bool $clusterActive,
        public string $workflowStatus,
        public int $sourceCount,
        public array $sourceCodes,
        public string $title,
        public ?string $employerName,
        public ?string $roleCode,
        public ?string $seniorityCode,
        public ?string $workMode,
        public bool $hasSalary,
        public ?int $salaryMaxMinor,
        public ?string $salaryCurrency,
        public ?string $salaryPeriod,
        public array $technologies,
        public ?string $employerId = null,
        public array $seniorityCodes = [],
        public array $workModes = [],
        public array $cities = [],
        public ?DateTimeImmutable $openUntil = null,
        public string $familyKey = '',
        public int $postings = 1,
    ) {}

    public function cursor(): FeedCursor
    {
        return new FeedCursor($this->score, $this->publishedAt, $this->firstSeenAt, $this->clusterId);
    }
}
