<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\SourceRunOverview;
use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Data\ListingStatusCounts;
use App\Modules\Operations\Application\Data\HealthCounts;
use App\Modules\Operations\Application\Data\SourceHealthOverview;
use App\Modules\Operations\Application\Data\SourceHealthRow;
use App\Modules\Operations\Application\Data\SourceListingCounts;
use App\Modules\Operations\Domain\SourceHealthState;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;

/**
 * Query: every source with its health state, listing counts and open quarantine
 * counts. Bounded to at most 5 queries however many sources, runs, listings or
 * quarantine entries exist.
 */
final readonly class SourceHealthOverviewQuery
{
    public function __construct(
        private SourceCatalog $catalog,
        private IngestionRunReader $runs,
        private QuarantinedRecordRepository $quarantine,
        private ListingReadRepository $listings,
        private SourceHealthRowAssembler $assembler,
        private BlockedEmployers $blocked,
    ) {}

    /**
     * @param  string|null  $hideBlockedFor  a user whose blocked companies are left out of the listing counts;
     *                                       null counts everything collected, which is what source health is about
     */
    public function __invoke(?string $hideBlockedFor = null): SourceHealthOverview
    {
        $excludedEmployerIds = $hideBlockedFor === null ? [] : array_keys($this->blocked->blockIdsByEmployerId($hideBlockedFor));
        $sources = $this->catalog->all();
        $sourceIds = array_map(
            static fn (SourceOverview $source): string => $source->id,
            $sources,
        );
        $overviews = $this->runs->overviewBySource($sourceIds);
        $quarantineCounts = $this->quarantine->openCountsBySource($sourceIds);
        $listingCounts = $this->listings->countsBySource($sourceIds, $excludedEmployerIds);

        $rows = [];
        $totalActive = 0;
        $totalStale = 0;
        $totalRemoved = 0;
        $totalQuarantine = 0;

        foreach ($sources as $source) {
            $runOverview = $overviews[$source->id] ?? SourceRunOverview::empty();
            $openQuarantine = $quarantineCounts[$source->id] ?? 0;
            $sourceListingCounts = SourceListingCounts::fromListings(
                $listingCounts[$source->id] ?? ListingStatusCounts::empty(),
            );

            $totalActive += $sourceListingCounts->active;
            $totalStale += $sourceListingCounts->stale;
            $totalRemoved += $sourceListingCounts->removed;
            $totalQuarantine += $openQuarantine;

            $rows[] = $this->assembler->assemble(
                $source,
                $runOverview->activity,
                $runOverview->metrics,
                $openQuarantine,
                $sourceListingCounts,
            );
        }

        return new SourceHealthOverview(
            rows: $rows,
            counts: $this->count($rows),
            listingCounts: new SourceListingCounts(
                total: $totalActive + $totalStale + $totalRemoved,
                active: $totalActive,
                stale: $totalStale,
                removed: $totalRemoved,
            ),
            openQuarantineCount: $totalQuarantine,
            hidesBlocked: $excludedEmployerIds !== [],
        );
    }

    /**
     * @param  list<SourceHealthRow>  $rows
     */
    private function count(array $rows): HealthCounts
    {
        $perState = array_count_values(array_map(static fn (SourceHealthRow $row): string => $row->state, $rows));

        return new HealthCounts(
            total: count($rows),
            healthy: $perState[SourceHealthState::Healthy->value] ?? 0,
            degraded: $perState[SourceHealthState::Degraded->value] ?? 0,
            blocked: $perState[SourceHealthState::Blocked->value] ?? 0,
            disabled: $perState[SourceHealthState::Disabled->value] ?? 0,
            neverRun: $perState[SourceHealthState::NeverRun->value] ?? 0,
        );
    }
}
