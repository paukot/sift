<?php

namespace App\Modules\Operations\Application\Data;

/**
 * What the form that adds a listing's vacancy to the applications needs: the
 * latest date an application can carry, the stages it can start at and how many
 * days later a follow-up is suggested (null when the user turned that off).
 */
final readonly class ApplicationTrackingView
{
    /**
     * @param  list<FilterOption>  $stages
     */
    public function __construct(
        public string $today,
        public array $stages,
        public ?int $followUpDays,
    ) {}
}
