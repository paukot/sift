<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\DiscoveryCursorRepository;
use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Application\Data\DiscoveredReferences;
use App\Modules\Ingestion\Application\Data\DiscoveryState;
use App\Modules\Ingestion\Application\Data\PollLimits;
use App\Modules\Ingestion\Application\Data\PreparedListing;
use App\Modules\Ingestion\Domain\DiscoveryCursorConflict;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\TrackedListing;
use App\Modules\Listings\Application\FindTrackedListings;
use App\Modules\Listings\Application\RecordDiscoveryPresence;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\Failure\FailureCategory;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Walks a source's discovery pages and commits each page durably (docs/04,
 * sections 4.2 to 4.4), so a retry resumes where the last page ended.
 *
 * Per page:
 * 1. `discover()` reads the page (the only network call of the page, outside
 *    any transaction). A failure leaves the stored cursor on this page.
 * 2. For an inline source (`requiresDetailFetch` false) every in-scope
 *    reference is read with `fetch()` and `normalize()` before the
 *    transaction. For such a source `fetch()` works from the reference hints
 *    and sends no request, so the page is uniform whatever the board. A
 *    listing that is invalid is recorded as an error and skipped; any other
 *    failure stops the page.
 * 3. One database transaction then commits the page: every prepared candidate
 *    goes through CommitListing; a tracked listing that is out of scope, or
 *    that belongs to a detail-fetching source, only gets a discovery sighting;
 *    the in-scope references of a detail-fetching source are handed to
 *    DispatchesFetchTasks::plan() (PlanFetchTasks turns them into backlog entries); every
 *    external id of the page is added to the run's seen set; and the next
 *    cursor is saved with compare-and-swap. The page and its cursor stand or
 *    fall together.
 * 4. Only after the commit does the caller's progress change and `$afterPage`
 *    run (it persists the run counters).
 *
 * A pass resumes from the stored cursor. A new pass starts at page one when
 * the last one completed, when the adapter version changed, or when nothing is
 * stored. Resuming inside the same run keeps its tallies; continuing another
 * run's unfinished pass starts fresh tallies and the pass is then never
 * `discoveryComplete`, because this run did not see the first pages.
 *
 * Bounds: the page budget (adapter capability and PollLimits) and, for inline
 * sources, the per-run listing limit are checked BEFORE each page. A page is
 * never split, so the cursor always points at a whole page; a run that hits a
 * budget is `truncated` and the next run continues from the cursor.
 *
 * A source failure from `discover()` or an adapter propagates to RunSourcePoll
 * (which classifies it); earlier pages stay committed.
 */
final readonly class DiscoverSource
{
    public function __construct(
        private DiscoveryCursorRepository $cursors,
        private SeenListingRegistry $seen,
        private FindTrackedListings $findTracked,
        private RecordDiscoveryPresence $recordPresence,
        private CommitListing $commit,
        private DispatchesFetchTasks $fetchTasks,
        private ResolveFetchBudget $fetchBudget,
        private RecordIngestionError $recordError,
        private QuarantineRecord $quarantine,
        private PollLimits $limits,
        private Clock $clock,
    ) {}

    /**
     * @param  Closure(PollProgress): void|null  $afterPage  Called after each committed page.
     *
     * @throws SourceFailure
     * @throws DiscoveryCursorConflict When another writer moved the cursor.
     */
    public function __invoke(
        IngestionRun $run,
        SourceIdentity $source,
        SourcePolicy $policy,
        SourceAdapter $adapter,
        PollProgress $progress,
        ?Closure $afterPage = null,
    ): void {
        $capabilities = $adapter->capabilities();
        [$state, $cursor] = $this->resume($this->cursors->find($source->id), $run, $source, $capabilities, $progress);

        if ($state->runId === $run->id && $state->completed) {
            return;
        }

        $maxPages = $this->limits->pageBudget($capabilities->maxDiscoveryPagesPerRun);
        $context = new NormalizationContext(
            sourceCode: $policy->sourceCode,
            policyVersion: $policy->version,
            parserVersion: $capabilities->adapterVersion,
            normalizedAt: $this->clock->now()->toDateTimeImmutable(),
            mayKeepDescription: $policy->terms->permissions->storeDescription,
        );

        while (true) {
            if ($progress->pages >= $maxPages || $progress->fetched >= $this->limits->maxListingsPerRun) {
                $progress->truncated = true;
                break;
            }

            $page = $adapter->discover($cursor, $policy);
            $prepared = $capabilities->requiresDetailFetch ? [] : $this->prepare($page, $adapter, $policy, $context);
            $next = clone $progress;

            $state = DB::transaction(fn (): DiscoveryState => $this->commitPage($run, $source, $policy, $capabilities, $page, $prepared, $state, $next));

            $progress->adopt($next);

            if ($afterPage !== null) {
                $afterPage($progress);
            }

            if ($page->nextCursor === null) {
                break;
            }

            $cursor = $page->nextCursor;
        }

        if ($capabilities->requiresDetailFetch) {
            $this->fetchTasks->dispatchPlanned($run->id, $source->id, ($this->fetchBudget)($policy, $capabilities));
        }
    }

    /**
     * Decide where this attempt starts and with which tallies.
     *
     * @return array{0: DiscoveryState, 1: DiscoveryCursor}
     */
    private function resume(DiscoveryState $stored, IngestionRun $run, SourceIdentity $source, SourceCapabilities $capabilities, PollProgress $progress): array
    {
        $state = $stored;

        if ($stored->version > 0 && $stored->adapterVersion !== null && $stored->adapterVersion !== $capabilities->adapterVersion) {
            $state = DiscoveryState::at($source->id, DiscoveryCursor::initial(), null, false, [], null, $stored->lastSuccessAt, $stored->version);
        }

        if ($state->runId === $run->id) {
            $progress->adopt(PollProgress::restore($state->progress));

            return [$state, $state->completed ? DiscoveryCursor::initial() : $state->cursor()];
        }

        if ($state->isMidPass()) {
            $progress->startedFromInitial = false;

            return [$state, $state->cursor()];
        }

        return [$state, DiscoveryCursor::initial()];
    }

    /**
     * Read every in-scope reference of an inline page. Per-listing data
     * problems become rejected entries; everything else propagates.
     *
     * @return array<int, PreparedListing>
     */
    private function prepare(DiscoveryPage $page, SourceAdapter $adapter, SourcePolicy $policy, NormalizationContext $context): array
    {
        $prepared = [];

        foreach ($page->references as $index => $reference) {
            if (! $reference->inScope) {
                continue;
            }

            try {
                $acquired = $adapter->fetch($reference, $policy);
                $prepared[$index] = PreparedListing::ready($acquired, $adapter->normalize($acquired, $context));
            } catch (InvalidDomainData|ParseChanged|ResponseRejected $failure) {
                $prepared[$index] = PreparedListing::rejected($failure);
            }
        }

        return $prepared;
    }

    /**
     * @param  array<int, PreparedListing>  $prepared
     */
    private function commitPage(
        IngestionRun $run,
        SourceIdentity $source,
        SourcePolicy $policy,
        SourceCapabilities $capabilities,
        DiscoveryPage $page,
        array $prepared,
        DiscoveryState $state,
        PollProgress $next,
    ): DiscoveryState {
        $externalIds = array_map(static fn (ListingReference $reference): string => $reference->externalId, $page->references);
        $tracked = ($this->findTracked)($source->id, $externalIds);
        $sighting = new ObservationContext($run->id, ObservationKind::Discovery, $this->clock->now()->toDateTimeImmutable());
        $planned = [];

        $next->pages++;
        $next->discovered += count($page->references);
        $next->skippedOutOfScope += $page->skippedOutOfScope;

        foreach ($page->references as $index => $reference) {
            if (! $reference->inScope) {
                $next->skippedOutOfScope++;
                $this->recordSighting($source, $reference, $tracked, $sighting, $next);

                continue;
            }

            if ($capabilities->requiresDetailFetch) {
                $this->recordSighting($source, $reference, $tracked, $sighting, $next);
                $planned[] = $reference;

                continue;
            }

            $next->fetched++;
            $this->commitInline($run, $source, $policy, $reference, $prepared[$index], $next);
        }

        if ($planned !== []) {
            $this->fetchTasks->plan(new DiscoveredReferences($run->id, $source->id, $source->code, $planned, $tracked, ($this->fetchBudget)($policy, $capabilities)));
        }

        $this->seen->remember($run->id, $externalIds);

        $finished = $page->nextCursor === null;
        $next->finished = $finished;

        return $this->cursors->save(DiscoveryState::at(
            sourceId: $source->id,
            cursor: $page->nextCursor ?? DiscoveryCursor::initial(),
            runId: $run->id,
            completed: $finished,
            progress: $next->toState(),
            adapterVersion: $capabilities->adapterVersion,
            lastSuccessAt: $finished ? $sighting->observedAt : $state->lastSuccessAt,
            version: $state->version,
        ));
    }

    private function commitInline(
        IngestionRun $run,
        SourceIdentity $source,
        SourcePolicy $policy,
        ListingReference $reference,
        PreparedListing $prepared,
        PollProgress $next,
    ): void {
        if ($prepared->failure !== null || $prepared->candidate === null || $prepared->acquired === null) {
            if ($prepared->failure !== null) {
                $this->recordError->fromFailure($run->id, $prepared->failure, $reference->externalId);
                $stage = match (true) {
                    $prepared->failure instanceof ParseChanged => QuarantineStage::Parse,
                    $prepared->failure instanceof ResponseRejected => QuarantineStage::Fetch,
                    default => QuarantineStage::Normalize,
                };
                $this->quarantine->fromThrowable(
                    $source->id,
                    $run->id,
                    $stage,
                    $prepared->failure,
                    $reference->externalId,
                    $reference->url,
                );
                $next->quarantined++;

                if ($prepared->failure instanceof ParseChanged) {
                    $next->parseFailures++;
                } else {
                    $next->invalid++;
                }
            } else {
                $next->invalid++;
            }

            return;
        }

        try {
            $next->countCommitted(($this->commit)($source, $policy, $run->id, $prepared->candidate, $prepared->acquired));
        } catch (ListingIdentityConflict $conflict) {
            $next->invalid++;
            $next->quarantined++;
            ($this->recordError)(
                $run->id,
                FailureCategory::InvalidDomainData->value,
                'listing_identity_conflict',
                'The canonical URL belongs to another listing of this source.',
                false,
                $reference->externalId,
            );
            $this->quarantine->fromThrowable(
                $source->id,
                $run->id,
                QuarantineStage::Commit,
                $conflict,
                $reference->externalId,
                $reference->url,
            );
        } catch (InvalidDomainData|ParseChanged $invalid) {
            $next->quarantined++;

            if ($invalid instanceof ParseChanged) {
                $next->parseFailures++;
            } else {
                $next->invalid++;
            }

            $this->recordError->fromFailure($run->id, $invalid, $reference->externalId);
            $this->quarantine->fromThrowable(
                $source->id,
                $run->id,
                $invalid instanceof ParseChanged ? QuarantineStage::Parse : QuarantineStage::Normalize,
                $invalid,
                $reference->externalId,
                $reference->url,
            );
        }
    }

    /**
     * @param  array<string, TrackedListing>  $tracked
     */
    private function recordSighting(SourceIdentity $source, ListingReference $reference, array $tracked, ObservationContext $sighting, PollProgress $next): void
    {
        if (! isset($tracked[$reference->externalId])) {
            return;
        }

        $presence = ($this->recordPresence)($source->id, $reference->externalId, $sighting);

        if ($presence !== null) {
            $next->countPresence($presence);
        }
    }
}
