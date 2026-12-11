<?php

namespace App\Shared;

use App\Shared\Clock\Clock;
use App\Shared\Clock\SystemClock;
use App\Shared\Http\DnsHostResolver;
use App\Shared\Http\HostResolver;
use App\Shared\Http\ResponseGuard;
use App\Shared\Http\ResponseLimits;
use App\Shared\Observability\LogContext;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the technical ports in app/Shared. It carries no module behaviour.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(HostResolver::class, DnsHostResolver::class);
        $this->app->singleton(LogContext::class);
        $this->app->bind(ResponseLimits::class, fn (): ResponseLimits => ResponseLimits::fromConfig());
        $this->app->bind(ResponseGuard::class, fn (): ResponseGuard => new ResponseGuard(ResponseLimits::fromConfig()));
    }
}
