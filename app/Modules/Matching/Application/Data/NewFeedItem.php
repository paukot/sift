<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Deduplication\Domain\ClusterStatus;
use DateTimeImmutable;

/**
 * One projected feed row. The workflow status is not part of it: the workflow
 * module owns that column and a projection never overwrites it.
 */
final readonly class NewFeedItem
{
    /**
     * @param  list<string>  $sourceCodes
     * @param  list<string>  $technologies
     */
    public function __construct(
        public string $id,
        public string $userId,
        public string $clusterId,
        public string $representativeListingId,
        public string $representativeSnapshotId,
        public string $bestEvaluationId,
        public string $presetId,
        public string $presetVersionId,
        public string $presetName,
        public int $score,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public ?DateTimeImmutable $materialChangeAt,
        public ClusterStatus $clusterStatus,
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
        public string $projectionVersion,
        public DateTimeImmutable $projectedAt,
    ) {}
}
