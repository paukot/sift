<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Deduplication\Domain\ClusterStatus;
use DateTimeImmutable;

/**
 * One projected feed row. The workflow status is only the starting value of a
 * row that does not exist yet: the status the user has already set on the
 * vacancy, or `new`. The workflow module owns that column, so an update of an
 * existing row never touches it.
 */
final readonly class NewFeedItem
{
    /**
     * @param  list<string>  $sourceCodes
     * @param  list<string>  $technologies
     * @param  list<string>  $cities  city codes of the places the vacancy is listed in
     * @param  list<string>  $contractTypes  contract type codes the vacancy offers
     * @param  list<string>  $seniorityCodes  every seniority level the vacancy is open to
     * @param  list<string>  $workModes  every work mode the vacancy offers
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
        public string $projectionVersion,
        public DateTimeImmutable $projectedAt,
        public string $familyKey,
        public ?string $employerId = null,
        public array $cities = [],
        public array $contractTypes = [],
        public array $seniorityCodes = [],
        public array $workModes = [],
        public ?DateTimeImmutable $openUntil = null,
    ) {}
}
