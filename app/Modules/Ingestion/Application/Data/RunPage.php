<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\IngestionRun;

/**
 * One page of a source's runs, newest first. The cursors are opaque strings:
 * pass one back unchanged to read the neighbouring page.
 */
final readonly class RunPage
{
    /**
     * @param  list<IngestionRun>  $runs
     */
    public function __construct(
        public array $runs,
        public ?string $nextCursor,
        public ?string $previousCursor,
    ) {}
}
