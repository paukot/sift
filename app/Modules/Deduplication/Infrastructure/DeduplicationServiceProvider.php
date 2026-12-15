<?php

namespace App\Modules\Deduplication\Infrastructure;

use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Infrastructure\Persistence\EloquentClusterRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Deduplication application contracts to their Eloquent
 * implementation. It carries no behaviour.
 */
final class DeduplicationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClusterRepository::class, EloquentClusterRepository::class);
        $this->app->bind(ClusterDirectory::class, EloquentClusterRepository::class);
    }
}
