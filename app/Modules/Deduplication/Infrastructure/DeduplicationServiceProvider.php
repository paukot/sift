<?php

namespace App\Modules\Deduplication\Infrastructure;

use App\Modules\Deduplication\Application\Contracts\BlockingKeyRepository;
use App\Modules\Deduplication\Application\Contracts\ClusterAutoMerger;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\NoOpClusterAutoMerger;
use App\Modules\Deduplication\Infrastructure\Persistence\EloquentBlockingKeyRepository;
use App\Modules\Deduplication\Infrastructure\Persistence\EloquentClusterRepository;
use App\Modules\Deduplication\Infrastructure\Persistence\EloquentDedupCandidateRepository;
use App\Modules\Deduplication\Infrastructure\Persistence\EloquentDedupOverrideRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Deduplication application contracts to their Eloquent
 * implementations. It carries no behaviour.
 */
final class DeduplicationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClusterRepository::class, EloquentClusterRepository::class);
        $this->app->bind(ClusterDirectory::class, EloquentClusterRepository::class);
        $this->app->bind(DedupCandidateRepository::class, EloquentDedupCandidateRepository::class);
        $this->app->bind(DedupOverrideRepository::class, EloquentDedupOverrideRepository::class);
        $this->app->bind(BlockingKeyRepository::class, EloquentBlockingKeyRepository::class);
        $this->app->bind(ClusterAutoMerger::class, NoOpClusterAutoMerger::class);
    }
}
