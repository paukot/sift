<?php

namespace App\Modules\Matching\Application\Data;

/**
 * A page of the feed together with what the filter controls need: the choices
 * that can actually match for this user, and display names for source codes.
 */
final readonly class FeedView
{
    /**
     * @param  list<FilterOption>  $presets
     * @param  list<FilterOption>  $sources
     * @param  list<FilterOption>  $seniorities
     * @param  list<FilterOption>  $statuses
     * @param  array<string, string>  $blockIdsByEmployerId
     * @param  array<string, FeedRowActions>  $actions  by cluster id
     * @param  list<FilterOption>  $technologies
     * @param  list<FilterOption>  $cities
     * @param  list<FilterOption>  $contractTypes
     * @param  string|null  $employerName  of the employer the filter names
     */
    public function __construct(
        public FeedPage $page,
        public array $presets,
        public array $sources,
        public array $seniorities,
        public array $statuses,
        public array $blockIdsByEmployerId = [],
        public array $actions = [],
        public array $technologies = [],
        public array $cities = [],
        public array $contractTypes = [],
        public ?string $employerName = null,
    ) {}
}
