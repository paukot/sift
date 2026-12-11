<?php

namespace App\Modules\Operations\Application\Data;

final readonly class SourceDetail
{
    /**
     * @param  list<IngestionRunSummary>  $runs  One page, newest first.
     * @param  list<RunErrorSummary>  $errors  The newest errors across all runs of the source.
     */
    public function __construct(
        public SourceHealthRow $source,
        public ?PolicySummary $policy,
        public array $runs,
        public ?string $nextRunsCursor,
        public ?string $previousRunsCursor,
        public int $runsPerPage,
        public array $errors,
    ) {}
}
