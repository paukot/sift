<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\QuarantinedItem;
use App\Modules\Ingestion\Application\Data\QuarantinedPage;
use App\Modules\Ingestion\Application\Data\QuarantineEntry;
use DateTimeImmutable;

interface QuarantinedRecordRepository
{
    /**
     * Store a sanitized quarantine record, collapsing open duplicates of
     * `(source_id, external_id, reason_code)` by incrementing `occurrences`.
     */
    public function record(QuarantineEntry $entry, DateTimeImmutable $now): string;

    /**
     * Mark open quarantine records for one listing resolved after a successful
     * observation commit. Returns the number of rows resolved.
     */
    public function resolveForListing(string $sourceId, string $externalId, string $runId, DateTimeImmutable $now): int;

    /**
     * Mark an open record discarded by the admin. Returns false when not found
     * or already closed.
     */
    public function discard(string $recordId, ?string $note, DateTimeImmutable $now): bool;

    public function find(string $recordId): ?QuarantinedItem;

    public function openPage(?string $sourceId, int $page, int $perPage): QuarantinedPage;

    /**
     * Count of open quarantine rows per source id.
     *
     * @param  list<string>  $sourceIds
     * @return array<string, int>
     */
    public function openCountsBySource(array $sourceIds): array;
}
