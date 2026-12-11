<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Data\LifecycleResult;
use App\Modules\Listings\Application\Data\NewObservation;
use App\Modules\Listings\Domain\DiscoveryCompleteness;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\LifecycleThresholds;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Applies the missing and removed lifecycle of a source after a run (docs/04,
 * section 4.5). An absent list entry is weak evidence, so it counts only when
 * the run is good evidence: a failed source must never cause mass removals.
 *
 * CONTRACT. The caller passes DiscoveryCompleteness::Complete ONLY when the run
 * succeeded AND discovery was complete: every page was read, nothing was
 * truncated, skipped, failed, blocked, denied by policy, cancelled or partial.
 * For every other final state the caller passes Incomplete, and this service
 * then changes NOTHING (no counter, no status, no observation, no event) and
 * returns LifecycleResult::notApplied().
 *
 * For a complete run, in one transaction and for the source's active and stale
 * listings that were NOT in `$seenExternalIds`: write one `absent` discovery
 * observation (the unique key makes a repeat of the same run a no-op that does
 * not count twice), add one to missing_run_count, and move active -> stale at
 * `stale_after` and stale -> removed at `removed_after` successive such runs
 * (LifecycleThresholds, defaults 2 and 4, configurable per source), with a
 * status event and removed_at. Listings that WERE seen get their counter reset
 * and a stale or removed one is reactivated (normally already done at the time
 * of the sighting; repeated here so the result does not depend on it).
 *
 * Returns the number of tracked listings the run omitted (for the run's
 * missing counter) and the transitions made. ListingLifecycleChanged events are
 * dispatched after commit.
 */
final readonly class ApplyListingLifecycle
{
    public function __construct(
        private ListingRepository $listings,
        private ObservationRepository $observations,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    /**
     * @param  iterable<string>  $seenExternalIds
     */
    public function __invoke(
        string $sourceId,
        string $runId,
        iterable $seenExternalIds,
        DiscoveryCompleteness $completeness,
        ?LifecycleThresholds $thresholds = null,
    ): LifecycleResult {
        if ($completeness !== DiscoveryCompleteness::Complete) {
            return LifecycleResult::notApplied();
        }

        $seen = [];

        foreach ($seenExternalIds as $externalId) {
            $seen[(string) $externalId] = true;
        }

        return DB::transaction(fn (): LifecycleResult => $this->apply($sourceId, $runId, $seen, $thresholds ?? new LifecycleThresholds));
    }

    /**
     * @param  array<string, true>  $seen
     */
    private function apply(string $sourceId, string $runId, array $seen, LifecycleThresholds $thresholds): LifecycleResult
    {
        $now = $this->clock->now();
        $events = [];
        $missing = 0;
        $markedStale = 0;
        $markedRemoved = 0;
        $reactivated = 0;

        foreach ($this->listings->liveListings($sourceId) as $tracked) {
            if (isset($seen[$tracked->externalId])) {
                continue;
            }

            $missing++;

            $recorded = $this->observations->insertIfAbsent(new NewObservation(
                listingId: $tracked->listingId,
                runId: $runId,
                kind: ObservationKind::Discovery,
                observedAt: $now,
                result: ObservationResult::Absent,
            ));

            if ($recorded === null) {
                continue;
            }

            $count = $this->listings->incrementMissing($tracked->listingId);
            $target = $thresholds->statusAfter($tracked->status, $count);

            if ($target === $tracked->status) {
                continue;
            }

            $reason = $target === LifecycleStatus::Removed ? 'missing_removed_threshold' : 'missing_stale_threshold';
            $this->listings->changeStatus($tracked->listingId, $tracked->status, $target, $reason, $runId, $now);
            $events[] = new ListingLifecycleChanged($tracked->listingId, $sourceId, $tracked->status, $target, $reason, $runId);

            $target === LifecycleStatus::Removed ? $markedRemoved++ : $markedStale++;
        }

        foreach (array_chunk(array_map(strval(...), array_keys($seen)), 1000) as $chunk) {
            foreach ($this->listings->findTracked($sourceId, $chunk) as $tracked) {
                if ($tracked->missingRunCount > 0) {
                    $this->listings->resetMissing($tracked->listingId);
                }

                if ($tracked->status !== LifecycleStatus::Active) {
                    $this->listings->changeStatus($tracked->listingId, $tracked->status, LifecycleStatus::Active, 'observed_again', $runId, $now);
                    $events[] = new ListingLifecycleChanged($tracked->listingId, $sourceId, $tracked->status, LifecycleStatus::Active, 'observed_again', $runId);
                    $reactivated++;
                }
            }
        }

        if ($events !== []) {
            DB::afterCommit(function () use ($events): void {
                foreach ($events as $event) {
                    $this->events->dispatch($event);
                }
            });
        }

        return new LifecycleResult(true, $missing, $markedStale, $markedRemoved, $reactivated);
    }
}
