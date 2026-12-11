<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Operations\Application\Data\HealthCounts;
use App\Modules\Operations\Application\Data\SourceHealthOverview;
use App\Modules\Operations\Application\Data\SourceHealthRow;
use App\Modules\Operations\Domain\SourceHealthState;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;

/**
 * Query: every source with its health state. It reads all sources with their
 * open policy in two queries and their run activity in three more, however
 * many sources and runs exist.
 */
final readonly class SourceHealthOverviewQuery
{
    public function __construct(
        private SourceCatalog $catalog,
        private IngestionRunReader $runs,
        private SourceHealthRowAssembler $assembler,
    ) {}

    public function __invoke(): SourceHealthOverview
    {
        $sources = $this->catalog->all();
        $activity = $this->runs->activityBySource(array_map(
            static fn (SourceOverview $source): string => $source->id,
            $sources,
        ));

        $rows = array_map(
            fn (SourceOverview $source): SourceHealthRow => $this->assembler->assemble(
                $source,
                $activity[$source->id] ?? SourceRunActivity::none(),
            ),
            $sources,
        );

        return new SourceHealthOverview($rows, $this->count($rows));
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
