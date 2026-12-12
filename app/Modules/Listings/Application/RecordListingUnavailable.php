<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Data\NewObservation;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\RecordedObservation;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Domain\ObservationResult;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Records that the detail page of a TRACKED listing answered 404 or 410. It
 * writes one `unavailable` detail observation for (listing, run), keeping the
 * current snapshot id and the HTTP status, and nothing else: no status change,
 * no missing counter, no last_seen_at, no last_checked_at. A page that cannot
 * be read is weak evidence; only the lifecycle of complete discovery runs
 * removes a listing. A repeat for the same run is a no-op (`replayed`).
 *
 * Returns null when the listing is not tracked: there is nothing to attach the
 * observation to.
 */
final readonly class RecordListingUnavailable
{
    public function __construct(
        private ListingRepository $listings,
        private ObservationRepository $observations,
    ) {}

    public function __invoke(string $sourceId, string $externalId, ObservationContext $context): ?RecordedObservation
    {
        if ($context->kind !== ObservationKind::Detail) {
            throw new InvalidArgumentException('An unavailable page is always a detail observation.');
        }

        return DB::transaction(fn (): ?RecordedObservation => $this->record($sourceId, $externalId, $context));
    }

    private function record(string $sourceId, string $externalId, ObservationContext $context): ?RecordedObservation
    {
        $listing = $this->listings->lockExisting($sourceId, $externalId);

        if ($listing === null) {
            return null;
        }

        $existing = $this->observations->find($listing->listingId, $context->runId, ObservationKind::Detail);

        if ($existing !== null) {
            return new RecordedObservation(
                outcome: ObservationOutcome::Unchanged,
                listingId: $listing->listingId,
                snapshotId: $existing->snapshotId ?? $listing->currentSnapshotId,
                observationId: $existing->id,
                replayed: true,
            );
        }

        $observationId = $this->observations->insertIfAbsent(new NewObservation(
            listingId: $listing->listingId,
            runId: $context->runId,
            kind: ObservationKind::Detail,
            observedAt: $context->observedAt,
            result: ObservationResult::Unavailable,
            snapshotId: $listing->currentSnapshotId,
            httpStatus: $context->httpStatus,
            availabilitySignal: $context->availabilitySignal,
        ));

        return new RecordedObservation(
            outcome: ObservationOutcome::Unchanged,
            listingId: $listing->listingId,
            snapshotId: $listing->currentSnapshotId,
            observationId: (string) $observationId,
        );
    }
}
