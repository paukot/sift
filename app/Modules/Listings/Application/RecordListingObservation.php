<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Application\Data\NewObservation;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Application\Data\RecordedObservation;
use App\Modules\Listings\Application\Data\StoredSnapshot;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\FieldChange;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingContentDiff;
use App\Modules\Listings\Domain\ListingDiscovered;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Domain\ObservationResult;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Records one successful observation of a listing, idempotently (docs/04,
 * section 4.4, steps 6 to 9). Everything happens in ONE database transaction:
 *
 *  1. the listing is found or created by (source, external id) with a row lock,
 *     so two concurrent identical records cannot create two rows;
 *  2. a record for the same run and kind that was already recorded is a no-op
 *     and returns outcome `unchanged` with `replayed` set (the unique key
 *     (listing, run, kind) backs this at the database level);
 *  3. the normalized content hash (ContentHasher) is compared with the current
 *     snapshot's hash: equal means observation only, different or first time
 *     means a new snapshot (number + 1, the previous one closed at the new
 *     valid_from), its salary ranges and term links, and, for a known listing,
 *     one change event per changed field with its materiality;
 *  4. a stale or removed listing that is observed again becomes active again,
 *     with reactivated_at and a status event;
 *  5. last_seen_at and the missing-run counter are updated, last_checked_at on
 *     every successful check and last_detail_fetched_at for detail checks.
 *
 * The first snapshot of a listing writes no change events: there is nothing to
 * compare it with. The employer is resolved only when a snapshot is written.
 * Domain events (ListingDiscovered, ListingSnapshotChanged,
 * ListingLifecycleChanged) are dispatched after the outermost commit only.
 *
 * Throws ListingIdentityConflict when the canonical url belongs to another
 * listing of the same source. Does not catch anything else: the caller (the
 * ingestion pipeline) decides what a failed record means.
 */
final readonly class RecordListingObservation
{
    public function __construct(
        private ListingRepository $listings,
        private ObservationRepository $observations,
        private SnapshotRepository $snapshots,
        private EmployerRepository $employers,
        private EmployerNameNormalizer $employerNames,
        private ContentHasher $hasher,
        private AssembleSnapshot $assemble,
        private Dispatcher $events,
    ) {}

    public function __invoke(ObservedListing $observed, ObservationContext $context): RecordedObservation
    {
        return DB::transaction(fn (): RecordedObservation => $this->record($observed, $context));
    }

    private function record(ObservedListing $observed, ObservationContext $context): RecordedObservation
    {
        /** @var list<object> $events */
        $events = [];

        $locked = $this->listings->lockOrCreate($observed->sourceId, $observed->externalId, $observed->canonicalUrl, $context->observedAt);
        $listing = $locked->listing;

        $existing = $this->observations->find($listing->listingId, $context->runId, $context->kind);

        if ($existing !== null) {
            return new RecordedObservation(
                outcome: ObservationOutcome::Unchanged,
                listingId: $listing->listingId,
                snapshotId: $existing->snapshotId ?? $listing->currentSnapshotId,
                observationId: $existing->id,
                replayed: true,
            );
        }

        $fingerprint = $this->hasher->fingerprint($observed);
        $current = $listing->currentSnapshotId === null ? null : $this->snapshots->find($listing->currentSnapshotId);
        $isNew = $current === null;
        $contentChanged = $current === null || $current->contentHash !== $fingerprint->hash;
        $snapshotId = $current?->id;
        $snapshotNumber = $current === null ? 1 : $current->snapshotNumber + 1;

        if ($contentChanged) {
            $employerId = $this->resolveEmployer($observed);
            $validFrom = $this->validFrom($current, $context);

            if ($current !== null) {
                $this->snapshots->close($current->id, $validFrom);
            }

            $snapshotId = $this->snapshots->create(($this->assemble)(
                $observed,
                $fingerprint,
                $listing->listingId,
                $snapshotNumber,
                $employerId,
                $context,
                $validFrom,
            ));

            $this->listings->attachSnapshot($listing->listingId, $snapshotId, $employerId, $observed->publishedAt, $observed->expiresAt);

            if ($current === null) {
                $events[] = new ListingDiscovered(
                    $listing->listingId, $listing->sourceId, $snapshotId, $context->runId, $fingerprint->hash, $fingerprint->hashVersion,
                    $observed->versions->dictionaryVersion, $observed->versions->normalizerVersion,
                );
            } else {
                $changes = ListingContentDiff::between($current->canonicalContent, $fingerprint->payload);
                $this->snapshots->recordChanges($listing->listingId, $current->id, $snapshotId, $changes, $context->observedAt);

                $events[] = new ListingSnapshotChanged(
                    $listing->listingId, $listing->sourceId, $current->id, $snapshotId, $snapshotNumber, $context->runId,
                    $fingerprint->hash, $fingerprint->hashVersion, $observed->versions->dictionaryVersion, $observed->versions->normalizerVersion,
                    array_any($changes, fn (FieldChange $change): bool => $change->materiality() === ChangeMateriality::Material),
                );
            }
        }

        $reactivated = ! $locked->created && $listing->status !== LifecycleStatus::Active;

        if ($locked->created) {
            $this->listings->changeStatus($listing->listingId, null, LifecycleStatus::Active, 'discovered', $context->runId, $context->observedAt);
        }

        if ($reactivated) {
            $this->listings->changeStatus($listing->listingId, $listing->status, LifecycleStatus::Active, 'observed_again', $context->runId, $context->observedAt);
            $events[] = new ListingLifecycleChanged($listing->listingId, $listing->sourceId, $listing->status, LifecycleStatus::Active, 'observed_again', $context->runId);
        }

        $this->listings->markSeen($listing->listingId, $context->observedAt);
        $this->listings->markChecked($listing->listingId, $context->observedAt, $context->kind === ObservationKind::Detail, $context->listFingerprint);

        $observationId = $this->observations->insertIfAbsent(new NewObservation(
            listingId: $listing->listingId,
            runId: $context->runId,
            kind: $context->kind,
            observedAt: $context->observedAt,
            result: ObservationResult::Present,
            contentHash: $fingerprint->hash,
            snapshotId: $snapshotId,
            httpStatus: $context->httpStatus,
            availabilitySignal: $context->availabilitySignal,
        ));

        if ($observationId === null) {
            throw new LogicException('The observation exists although the listing row is locked and none was found a moment ago.');
        }

        $this->dispatchAfterCommit($events);

        return new RecordedObservation(
            outcome: match (true) {
                $isNew => ObservationOutcome::Created,
                $contentChanged => ObservationOutcome::Changed,
                $reactivated => ObservationOutcome::Reactivated,
                default => ObservationOutcome::Unchanged,
            },
            listingId: $listing->listingId,
            snapshotId: $snapshotId,
            observationId: $observationId,
            snapshotCreated: $contentChanged,
            reactivated: $reactivated,
        );
    }

    private function resolveEmployer(ObservedListing $observed): ?string
    {
        if ($observed->employerName === null) {
            return null;
        }

        $normalized = $this->employerNames->normalize($observed->employerName);

        if ($normalized === '') {
            return null;
        }

        return $this->employers->resolve($observed->sourceId, trim($observed->employerName), $normalized);
    }

    /**
     * A snapshot never starts before the one it replaces, so an observation
     * delivered out of order cannot produce a negative validity window.
     */
    private function validFrom(?StoredSnapshot $current, ObservationContext $context): \DateTimeImmutable
    {
        if ($current !== null && $current->validFrom > $context->observedAt) {
            return $current->validFrom;
        }

        return $context->observedAt;
    }

    /**
     * @param  list<object>  $events
     */
    private function dispatchAfterCommit(array $events): void
    {
        if ($events === []) {
            return;
        }

        DB::afterCommit(function () use ($events): void {
            foreach ($events as $event) {
                $this->events->dispatch($event);
            }
        });
    }
}
