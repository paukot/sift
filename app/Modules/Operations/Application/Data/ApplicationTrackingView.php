<?php

namespace App\Modules\Operations\Application\Data;

/**
 * What the form that adds a listing's vacancy to the applications needs: the
 * latest date an application can carry and the stages it can start at.
 */
final readonly class ApplicationTrackingView
{
    /**
     * @param  list<FilterOption>  $stages
     */
    public function __construct(
        public string $today,
        public array $stages,
    ) {}
}
