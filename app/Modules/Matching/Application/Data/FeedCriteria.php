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
    ) {}
}
