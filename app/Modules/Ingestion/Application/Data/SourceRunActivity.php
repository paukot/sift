<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\IngestionRun;
use DateTimeImmutable;

/**
 * What the runs of one source say about its recent past.
 */
final readonly class SourceRunActivity
{
    public function __construct(
        /** The newest run in any status, including one still queued or running. */
        public ?IngestionRun $lastAttempted,
        /** The newest run that reached a final status. */
        public ?IngestionRun $lastFinished,
        /** When the newest fully successful run finished. */
        public ?DateTimeImmutable $lastSucceededAt,
    ) {}

    public static function none(): self
    {
        return new self(null, null, null);
    }
}
