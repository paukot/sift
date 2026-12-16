<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The feed filters. Every filter is optional and they combine with AND. By
 * default a closed cluster (every source listing removed) is left out.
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
    ) {}

    /**
     * The same filters, leaving out the given workflow statuses.
     *
     * @param  list<string>  $statuses
     */
    public function withoutWorkflowStatuses(array $statuses): self
    {
        return new self(
            $this->presetId,
            $this->minScore,
            $this->workflowStatuses,
            $this->sourceCode,
            $this->workModes,
            $this->seniorityCodes,
            $this->hasSalary,
            $this->text,
            $this->includeClosed,
            $statuses,
            $this->showBlocked,
            $this->excludedEmployerIds,
        );
    }

    /**
     * The same filters, leaving out the given employers.
     *
     * @param  list<string>  $employerIds
     */
    public function excludingEmployers(array $employerIds): self
    {
        return new self(
            $this->presetId,
            $this->minScore,
            $this->workflowStatuses,
            $this->sourceCode,
            $this->workModes,
            $this->seniorityCodes,
            $this->hasSalary,
            $this->text,
            $this->includeClosed,
            $this->excludedWorkflowStatuses,
            $this->showBlocked,
            $employerIds,
        );
    }
}
