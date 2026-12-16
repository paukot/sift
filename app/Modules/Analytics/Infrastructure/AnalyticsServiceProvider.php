<?php

namespace App\Modules\Analytics\Infrastructure;

use App\Modules\Analytics\Application\Contracts\FactBuildDispatcher;
use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Contracts\FactStore;
use App\Modules\Analytics\Application\Contracts\FunnelReader;
use App\Modules\Analytics\Domain\ReportingCalendar;
use App\Modules\Analytics\Infrastructure\Jobs\QueueFactBuildDispatcher;
use App\Modules\Analytics\Infrastructure\Persistence\SqlFactReader;
use App\Modules\Analytics\Infrastructure\Persistence\SqlFactStore;
use App\Modules\Analytics\Infrastructure\Persistence\SqlFunnelReader;
use Illuminate\Support\ServiceProvider;

final class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FactStore::class, SqlFactStore::class);
        $this->app->bind(FactReader::class, SqlFactReader::class);
        $this->app->bind(FunnelReader::class, SqlFunnelReader::class);
        $this->app->bind(FactBuildDispatcher::class, QueueFactBuildDispatcher::class);
        $this->app->bind(ReportingCalendar::class, static fn (): ReportingCalendar => new ReportingCalendar(config()->string('sift.analytics.timezone')));
    }
}
