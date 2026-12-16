<?php

namespace App\Modules\Deduplication\Application\Data;

final readonly class WorkflowMergePreview
{
    public function __construct(
        public ?string $survivorSide,
        public ?string $survivorClusterId,
        public ?string $absorbedClusterId,
        public string $resultingStatus,
        public int $combinedNoteCount,
        public int $combinedTagCount,
        public bool $tagCapExceeded,
        public ?string $earliestFollowUpOn,
        public string $summary,
    ) {}
}
