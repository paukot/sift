<?php

namespace App\Modules\Summaries\Infrastructure;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Domain\SummaryProviderNotConfigured;
use App\Modules\Summaries\Infrastructure\Fake\FakeSummaryProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the summary provider. Phase 1 has no real Gemini client: the fake is
 * used while `sift.fakes.gemini` is on (the default in local and testing),
 * and resolving the provider with the fake off fails loudly instead of
 * falling back silently or reaching a network.
 */
final class SummariesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeSummaryProvider::class);

        $this->app->singleton(
            SummaryProvider::class,
            fn (Application $app): SummaryProvider => config()->boolean('sift.fakes.gemini')
                ? $app->make(FakeSummaryProvider::class)
                : throw SummaryProviderNotConfigured::fakeDisabledAndNoRealProvider(),
        );
    }
}
