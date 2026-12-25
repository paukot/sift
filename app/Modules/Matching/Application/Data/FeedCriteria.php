<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * The feed filters. Every filter is optional and they combine with AND. By
 * default a closed cluster (every source listing removed) and one whose listings
 * have all expired are left out.
 */
final readonly class FeedCriteria
{
    /**
     * @param  list<string>  $workflowStatuses  any of these statuses; empty means every status
     * @param  list<string>  $workModes  any of these work modes; empty means every mode
     * @param  list<string>  $seniorityCodes  any of these seniority codes; empty means every level
     * @param  list<string>  $excludedWorkflowStatuses  none of these statuses; applied together with $workflowStatuses
     * @param  bool  $showBlocked  keep the companies the user has blocked
     * @param  list<string>  $excludedEmployerIds  none of these employers
     * @param  list<string>  $technologies  every one of these technology codes
     * @param  list<string>  $cities  any of these city codes
     * @param  list<string>  $contractTypes  any of these contract type codes
     * @param  bool  $onlyNew  first seen after $since
     * @param  bool  $onlyChanged  materially changed after $since
     * @param  DateTimeImmutable|null  $since  the visit before this one; nothing is new or changed without it
     * @param  bool  $includeExpired  keep the vacancies whose listings have expired
     * @param  bool  $grouped  one row, the best that matches, for the postings one company runs under one title
     * @param  FeedSort  $sort  best match first, or the most recently published first
     */
    public function __construct(
        public ?string $presetId = null,
        public ?int $minScore = null,
        public array $workflowStatuses = [],
        public ?string $sourceCode = null,
        public array $workModes = [],
        public array $seniorityCodes = [],
        public ?bool $hasSalary = null,
        public ?string $text = null,
        public bool $includeClosed = false,
        public array $excludedWorkflowStatuses = [],
        public bool $showBlocked = false,
        public array $excludedEmployerIds = [],
        public array $technologies = [],
        public array $cities = [],
        public array $contractTypes = [],
        public ?string $employerId = null,
        public bool $onlyNew = false,
        public bool $onlyChanged = false,
        public ?DateTimeImmutable $since = null,
        public FeedSort $sort = FeedSort::Score,
        public bool $includeExpired = false,
        public bool $grouped = false,
    ) {}

    /**
     * The same filters, leaving out the given workflow statuses.
     *
     * @param  list<string>  $statuses
     */
    public function withoutWorkflowStatuses(array $statuses): self
    {
        return $this->with(['excludedWorkflowStatuses' => $statuses]);
    }

    /**
     * The same filters, leaving out the given employers.
     *
     * @param  list<string>  $employerIds
     */
    public function excludingEmployers(array $employerIds): self
    {
        return $this->with(['excludedEmployerIds' => $employerIds]);
    }

    /**
     * The same filters, with "new" and "changed" measured from the given moment.
     */
    public function since(?DateTimeImmutable $moment): self
    {
        return $this->with(['since' => $moment]);
    }

    /**
     * The same filters, with repeated postings of one job shown as one row.
     */
    public function grouped(): self
    {
        return $this->with(['grouped' => true]);
    }

    /**
     * @param  array<string, mixed>  $changes  by constructor parameter name
     */
    private function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
