<?php

namespace App\Modules\Sources\Infrastructure;

use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\CircuitBreakerConfig;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapter;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\BulldogjobAdapterFactory;
use App\Modules\Sources\Infrastructure\Adapters\Bulldogjob\JobDetailParser;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapterFactory;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\JustJoinItAdapter;
use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\JustJoinItAdapterFactory;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\NoFluffJobsAdapter;
use App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs\NoFluffJobsAdapterFactory;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\OfferDetailParser as PracujPlOfferDetailParser;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\PracujPlAdapter;
use App\Modules\Sources\Infrastructure\Adapters\PracujPl\PracujPlAdapterFactory;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolAdapter;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolAdapterFactory;
use App\Modules\Sources\Infrastructure\Http\PolicyEnforcingHttpClientFactory;
use App\Modules\Sources\Infrastructure\Parsing\NextDataExtractor;
use App\Modules\Sources\Infrastructure\Persistence\EloquentSourceCatalog;
use App\Modules\Sources\Infrastructure\Persistence\EloquentSourcePolicyRepository;
use App\Modules\Sources\Infrastructure\Persistence\EloquentSourceRepository;
use App\Modules\Sources\Infrastructure\Policies\BoardPolicyCatalog;
use Illuminate\Contracts\Foundation\Application;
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
        $this->app->bind(SourceCatalog::class, EloquentSourceCatalog::class);
        $this->app->bind(SourceHttpClientFactory::class, PolicyEnforcingHttpClientFactory::class);
        $this->app->bind(
            SourcePolicyCatalog::class,
            fn (Application $app): SourcePolicyCatalog => new BoardPolicyCatalog($app->environment(['local', 'testing']), $app->make('config')),
        );

        $this->app->bind(
            CircuitBreakerConfig::class,
            fn (): CircuitBreakerConfig => new CircuitBreakerConfig(
                parseFailureRatioThreshold: config()->float('sift.circuit_breaker.parse_failure_ratio_threshold', 0.5),
                parseFailureMinSample: config()->integer('sift.circuit_breaker.parse_failure_min_sample', 5),
                consecutiveParseFailureRuns: config()->integer('sift.circuit_breaker.consecutive_parse_failure_runs', 3),
                consecutiveFailedRuns: config()->integer('sift.circuit_breaker.consecutive_failed_runs', 1),
                consecutiveEmptyDiscoveryRuns: config()->integer('sift.circuit_breaker.consecutive_empty_discovery_runs', 2),
                initialCooldownSeconds: config()->integer('sift.circuit_breaker.initial_cooldown_seconds', 900),
                maxCooldownSeconds: config()->integer('sift.circuit_breaker.max_cooldown_seconds', 86400),
                accessBlockedInitialCooldownSeconds: config()->integer('sift.circuit_breaker.access_blocked_initial_cooldown_seconds', 3600),
                alertAfterConsecutiveFailures: max(1, config()->integer('sift.circuit_breaker.alert_after_consecutive_failures', 3)),
            ),
        );

        $this->app->when([BulldogjobAdapterFactory::class, JobDetailParser::class])
            ->needs(NextDataExtractor::class)
            ->give(fn (): NextDataExtractor => new NextDataExtractor(BulldogjobAdapter::SOURCE_CODE, 'Bulldogjob'));
        $this->app->when([PracujPlAdapterFactory::class, PracujPlOfferDetailParser::class])
            ->needs(NextDataExtractor::class)
            ->give(fn (): NextDataExtractor => new NextDataExtractor(PracujPlAdapter::SOURCE_CODE, 'Pracuj.pl'));

        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn (Application $app): SourceAdapterRegistry => new SourceAdapterRegistry(
                $this->adapterFactories($app),
                $app->make(SourceHttpClientFactory::class),
            ),
        );
    }

    /**
     * Adapter factories by source code. Real adapters are registered in every
     * environment; the fake adapter exists only locally and in tests.
     *
     * @return array<string, SourceAdapterFactory>
     */
    private function adapterFactories(Application $app): array
    {
        $factories = [
            JustJoinItAdapter::SOURCE_CODE => $app->make(JustJoinItAdapterFactory::class),
            NoFluffJobsAdapter::SOURCE_CODE => $app->make(NoFluffJobsAdapterFactory::class),
            BulldogjobAdapter::SOURCE_CODE => $app->make(BulldogjobAdapterFactory::class),
            TheProtocolAdapter::SOURCE_CODE => $app->make(TheProtocolAdapterFactory::class),
            PracujPlAdapter::SOURCE_CODE => $app->make(PracujPlAdapterFactory::class),
        ];

        if ($app->environment(['local', 'testing'])) {
            $factories[FakeSourceAdapter::SOURCE_CODE] = $app->make(FakeSourceAdapterFactory::class);
        }

        return $factories;
    }
}
