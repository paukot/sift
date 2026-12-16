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
    ) {}

    public function cursor(): FeedCursor
    {
        return new FeedCursor($this->score, $this->publishedAt, $this->firstSeenAt, $this->clusterId);
    }
}
