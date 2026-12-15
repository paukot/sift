<?php

namespace App\Modules\Listings\Infrastructure;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Infrastructure\Persistence\EloquentEmployerRepository;
use App\Modules\Listings\Infrastructure\Persistence\EloquentListingReadRepository;
use App\Modules\Listings\Infrastructure\Persistence\EloquentListingRepository;
use App\Modules\Listings\Infrastructure\Persistence\EloquentObservationRepository;
use App\Modules\Listings\Infrastructure\Persistence\EloquentSnapshotFactsReader;
use App\Modules\Listings\Infrastructure\Persistence\EloquentSnapshotRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Listings application contracts to their Eloquent implementations.
 * It carries no behaviour; the lifecycle thresholds are read from
 * config/sift.php by LifecycleThresholdsResolver.
 */
final class ListingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ListingRepository::class, EloquentListingRepository::class);
        $this->app->bind(ListingReadRepository::class, EloquentListingReadRepository::class);
        $this->app->bind(ObservationRepository::class, EloquentObservationRepository::class);
        $this->app->bind(SnapshotRepository::class, EloquentSnapshotRepository::class);
        $this->app->bind(SnapshotFactsReader::class, EloquentSnapshotFactsReader::class);
        $this->app->bind(EmployerRepository::class, EloquentEmployerRepository::class);
    }
}
