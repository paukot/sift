<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Data\NewObservation;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\RecordedObservation;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Domain\ObservationResult;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Records that a TRACKED listing was seen in a discovery page of a run, when no
 * detail fetch is made for it (the content is not re-checked, so no snapshot,
 * no hash and no last_checked_at). In one transaction it writes the unique
 * discovery observation for (listing, run), moves last_seen_at forward, resets
 * the missing-run counter and reactivates a stale or removed listing with a
 * status event. A repeat for the same run is a no-op (`replayed`).
 *
 * Returns null when the listing is not tracked: Ingestion finds out with
 * FindTrackedListings and fetches such references instead. Only discovery
 * observations are accepted.
 */
final readonly class RecordDiscoveryPresence
{
    public function __construct(
        private ListingRepository $listings,
        private ObservationRepository $observations,
        private Dispatcher $events,
    ) {}

    public function __invoke(string $sourceId, string $externalId, ObservationContext $context): ?RecordedObservation
    {
        if ($context->kind !== ObservationKind::Discovery) {
            throw new InvalidArgumentException('A presence record is always a discovery observation.');
        }

        return DB::transaction(fn (): ?RecordedObservation => $this->record($sourceId, $externalId, $context));
    }

    private function record(string $sourceId, string $externalId, ObservationContext $context): ?RecordedObservation
    {
        $listing = $this->listings->lockExisting($sourceId, $externalId);

        if ($listing === null) {
            return null;
        }

        $existing = $this->observations->find($listing->listingId, $context->runId, ObservationKind::Discovery);

        if ($existing !== null) {
            return new RecordedObservation(
                outcome: ObservationOutcome::Unchanged,
                listingId: $listing->listingId,
                snapshotId: $existing->snapshotId ?? $listing->currentSnapshotId,
                observationId: $existing->id,
                replayed: true,
            );
        }

        $reactivated = $listing->status !== LifecycleStatus::Active;

        if ($reactivated) {
            $this->listings->changeStatus($listing->listingId, $listing->status, LifecycleStatus::Active, 'observed_again', $context->runId, $context->observedAt);
        }

        $this->listings->markSeen($listing->listingId, $context->observedAt);

        $observationId = $this->observations->insertIfAbsent(new NewObservation(
            listingId: $listing->listingId,
            runId: $context->runId,
            kind: ObservationKind::Discovery,
            observedAt: $context->observedAt,
            result: ObservationResult::Present,
            snapshotId: $listing->currentSnapshotId,
            httpStatus: $context->httpStatus,
            availabilitySignal: $context->availabilitySignal,
        ));

        if ($reactivated) {
            $event = new ListingLifecycleChanged($listing->listingId, $listing->sourceId, $listing->status, LifecycleStatus::Active, 'observed_again', $context->runId);
            DB::afterCommit(fn () => $this->events->dispatch($event));
        }

        return new RecordedObservation(
            outcome: $reactivated ? ObservationOutcome::Reactivated : ObservationOutcome::Unchanged,
            listingId: $listing->listingId,
            snapshotId: $listing->currentSnapshotId,
            observationId: (string) $observationId,
            reactivated: $reactivated,
        );
    }
}
