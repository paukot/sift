<?php

namespace App\Modules\Taxonomy\Application\Data;

/**
 * The raw, board-specific labels an adapter extracted from one listing. Every
 * list holds the labels exactly as the board shows them; an adapter that has
 * only a flag (for example "remote") passes a representative label.
 */
final readonly class RawListingFacets
{
    /**
     * @param  list<string>  $seniorityLabels
     * @param  list<string>  $workModeLabels
     * @param  list<string>  $contractLabels
     * @param  list<string>  $technologyLabels
     * @param  list<string>  $locationTexts
     */
    public function __construct(
        public string $sourceCode,
        public string $title,
        public ?string $boardCategory = null,
        public array $seniorityLabels = [],
        public array $workModeLabels = [],
        public array $contractLabels = [],
        public array $technologyLabels = [],
        public array $locationTexts = [],
    ) {}
}
