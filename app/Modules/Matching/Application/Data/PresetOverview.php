<?php

namespace App\Modules\Matching\Application\Data;

/**
 * One row of the preset list.
 */
final readonly class PresetOverview
{
    public function __construct(
        public PresetSummary $preset,
        public ?PresetVersion $activeVersion,
        public int $versionCount,
        public int $matchCount,
    ) {}
}
