<?php

namespace App\Modules\Listings\Application\Contracts;

use App\Modules\Listings\Application\Data\NewObservation;
use App\Modules\Listings\Application\Data\StoredObservation;
use App\Modules\Listings\Domain\ObservationKind;
use DateTimeImmutable;

interface ObservationRepository
{
    public function find(string $listingId, string $runId, ObservationKind $kind): ?StoredObservation;

    /**
     * Inserts the observation unless one exists for (listing, run, kind).
     * Returns the new id, or null when the observation already existed.
     */
    public function insertIfAbsent(NewObservation $observation): ?string;

    /**
     * Deletes a source's observations made before the cutoff; the daily facts
     * already aggregate them. Returns the number deleted.
     */
    public function deleteBefore(string $sourceId, DateTimeImmutable $cutoff): int;
}
