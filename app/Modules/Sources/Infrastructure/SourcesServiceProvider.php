<?php

namespace App\Modules\Sources\Infrastructure;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Infrastructure\Persistence\EloquentSourcePolicyRepository;
use App\Modules\Sources\Infrastructure\Persistence\EloquentSourceRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Sources application contracts to their infrastructure. It only
 * binds services; it carries no behaviour and touches no other module.
 */
final class SourcesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SourcePolicyRepository::class, EloquentSourcePolicyRepository::class);
        $this->app->bind(SourceRepository::class, EloquentSourceRepository::class);
    }
}
