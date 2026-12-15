<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

/**
 * Validated job list result from one Bulldogjob skill page.
 */
final readonly class ParsedJobList
{
    /**
     * @param  list<ParsedJobRow>  $jobs
     */
    public function __construct(
        public array $jobs,
        public int $totalCount,
        public int $perPage,
        public bool $truncated,
    ) {}
}
