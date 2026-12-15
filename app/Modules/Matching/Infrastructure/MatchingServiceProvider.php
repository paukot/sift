<?php

namespace App\Modules\Matching\Infrastructure;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Infrastructure\Persistence\EloquentPresetRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Matching application contracts to their Eloquent implementations.
 * It carries no behaviour.
 */
final class MatchingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PresetRepository::class, EloquentPresetRepository::class);
    }
}
