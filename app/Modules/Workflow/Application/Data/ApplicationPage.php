<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * One page of the user's applications, with how many there are in all once the
 * filters are applied.
 */
final readonly class ApplicationPage
{
    /**
     * @param  list<ApplicationRow>  $rows
     */
    public function __construct(
        public array $rows,
        public int $page,
        public int $perPage,
        public int $total,
    ) {}
}
