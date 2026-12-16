<?php

namespace App\Modules\Settings\Infrastructure;

use App\Modules\Settings\Application\ApplyStoredSettings;
use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Modules\Settings\Infrastructure\Persistence\DatabaseSettingsStore;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the settings store and applies it to console commands and queued jobs;
 * web requests apply it in middleware.
 */
final class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SettingsStore::class, DatabaseSettingsStore::class);
        $this->app->singleton(ApplyStoredSettings::class);
    }

    public function boot(): void
    {
        $apply = fn () => ($this->app->make(ApplyStoredSettings::class))();

        Event::listen(CommandStarting::class, $apply);
        Queue::before($apply);
    }
}
