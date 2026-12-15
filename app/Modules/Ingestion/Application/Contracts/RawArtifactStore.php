<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\RawArtifactInput;
use DateTimeImmutable;

interface RawArtifactStore
{
    /**
     * Store a gzipped raw response body and metadata for `$retentionDays` days.
     */
    public function store(RawArtifactInput $input, int $retentionDays): string;

    /**
     * Delete expired raw files from disk and mark their database records deleted.
     */
    public function pruneExpired(DateTimeImmutable $now): int;

    /**
     * Delete every active raw artifact belonging to a source (revocation hook).
     */
    public function purgeForSource(string $sourceId, DateTimeImmutable $now): int;
}
