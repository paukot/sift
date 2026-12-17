<?php

namespace App\Modules\Notifications\Domain;

/**
 * Deterministic match or material-change input for rendering one Discord vacancy alert (docs/07, section 8).
 * Private workflow notes and application state are intentionally excluded from this contract.
 */
final readonly class RenderedMatchPayload
{
    /**
     * @param  list<string>  $reasons
     * @param  list<RenderedSourceLink>  $sourceLinks
     */
    public function __construct(
        public int $score,
        public string $presetName,
        public string $title,
        public string $employer,
        public string $workMode,
        public string $location,
        public string $salaryContext,
        public string $seniority,
        public array $reasons,
        public string $changedSummary,
        public ?string $aiSummary,
        public array $sourceLinks,
        public string $appClusterUrl,
        public bool $isUpdate = false,
        public ?string $detectedAtIso = null,
    ) {}
}
