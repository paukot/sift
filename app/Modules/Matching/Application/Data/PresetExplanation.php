<?php

namespace App\Modules\Matching\Application\Data;

/**
 * What one preset of the user made of a cluster. A preset appears whether it
 * selected the cluster or not, so an exclusion is explained like an inclusion.
 * Without evaluations the preset has no active version, or its recalculation
 * has not reached these listings yet.
 */
final readonly class PresetExplanation
{
    /**
     * @param  list<ListingEvaluationView>  $evaluations  best score first
     */
    public function __construct(
        public string $presetId,
        public string $presetName,
        public int $priority,
        public bool $enabled,
        public ?string $versionId,
        public ?int $versionNumber,
        public ?int $eligibilityThreshold,
        public ?int $notificationThreshold,
        public array $evaluations,
    ) {}

    public function isSelecting(): bool
    {
        foreach ($this->evaluations as $view) {
            if ($view->evaluation->eligible) {
                return true;
            }
        }

        return false;
    }
}
