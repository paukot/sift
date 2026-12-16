<?php

namespace App\Modules\Ingestion\Application\Contracts;

use DateTimeImmutable;

/**
 * What runs keep for troubleshooting: errors, quarantined records and the list
 * of listings each run saw. Some of it is parsed source content, so it has a
 * short life (docs/09, section 6).
 */
interface DiagnosticsStore
{
    /**
     * Deletes errors, settled quarantine records and seen-listing rows older
     * than the cutoff. Open quarantine records stay until the owner settles
     * them.
     *
     * @return array{errors_deleted: int, quarantine_deleted: int, seen_deleted: int}
     */
    public function deleteBefore(DateTimeImmutable $cutoff): array;

    /**
     * Deletes every quarantine record of a source, open or not. Returns the
     * number deleted.
     */
    public function deleteQuarantineForSource(string $sourceId): int;
}
