<?php

namespace App\Modules\Ingestion\Infrastructure;

use App\Modules\Ingestion\Application\Contracts\DiagnosticsStore;
use App\Modules\Ingestion\Application\Contracts\DiscoveryCursorRepository;
use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Contracts\FetchDispatcher;
use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\PollDispatcher;
use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Contracts\RawArtifactStore;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Application\Data\PollLimits;
use App\Modules\Ingestion\Application\PlanFetchTasks;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Ingestion\Infrastructure\Jobs\QueueFetchDispatcher;
use App\Modules\Ingestion\Infrastructure\Jobs\QueuePollDispatcher;
use App\Modules\Ingestion\Infrastructure\Persistence\DatabaseDiagnosticsStore;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentDiscoveryCursorRepository;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentFetchTaskRepository;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentIngestionRunReader;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentIngestionRunRepository;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentQuarantinedRecordRepository;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentRawArtifactStore;
use App\Modules\Ingestion\Infrastructure\Persistence\EloquentSeenListingRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Ingestion application contracts to their infrastructure and reads
 * the schedule and run limits from config/sift.php. It carries no behaviour.
 */
final class IngestionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IngestionRunRepository::class, EloquentIngestionRunRepository::class);
        $this->app->bind(IngestionRunReader::class, EloquentIngestionRunReader::class);
        $this->app->bind(PollDispatcher::class, QueuePollDispatcher::class);
        $this->app->bind(DiscoveryCursorRepository::class, EloquentDiscoveryCursorRepository::class);
        $this->app->bind(SeenListingRegistry::class, EloquentSeenListingRegistry::class);
        $this->app->bind(DispatchesFetchTasks::class, PlanFetchTasks::class);
        $this->app->bind(FetchTaskRepository::class, EloquentFetchTaskRepository::class);
        $this->app->bind(FetchDispatcher::class, QueueFetchDispatcher::class);
        $this->app->bind(QuarantinedRecordRepository::class, EloquentQuarantinedRecordRepository::class);
        $this->app->bind(RawArtifactStore::class, EloquentRawArtifactStore::class);
        $this->app->bind(DiagnosticsStore::class, DatabaseDiagnosticsStore::class);

        $this->app->bind(PollSchedule::class, function (): PollSchedule {
            /** @var array<string, int> $overrides */
            $overrides = array_map(intval(...), config()->array('sift.schedule.intervals', []));

            return new PollSchedule(
                defaultIntervalMinutes: config()->integer('sift.schedule.default_interval_minutes'),
                maxJitterSeconds: config()->integer('sift.schedule.jitter_seconds'),
                intervalMinutesBySource: $overrides,
            );
        });

        $this->app->bind(PollLimits::class, fn (): PollLimits => new PollLimits(
            maxDiscoveryPages: config()->integer('sift.ingestion.max_discovery_pages'),
            maxListingsPerRun: config()->integer('sift.ingestion.max_listings_per_run'),
            maxDiscoveryPagesCeiling: config()->integer('sift.ingestion.max_discovery_pages_ceiling', PollLimits::DEFAULT_PAGE_CEILING),
        ));
    }
}
