<?php

namespace App\Modules\Sources\Infrastructure;

use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapterFactory;
use App\Modules\Sources\Infrastructure\Http\PolicyEnforcingHttpClientFactory;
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
            fn (Application $app): SourcePolicyCatalog => new BoardPolicyCatalog($app->environment(['local', 'testing'])),
        );

        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn (Application $app): SourceAdapterRegistry => new SourceAdapterRegistry(
                $this->adapterFactories($app),
                $app->make(SourceHttpClientFactory::class),
            ),
        );
    }

    /**
     * Adapter factories by source code. The fake adapter exists only in the
     * local and testing environments, like its source record.
     *
     * @return array<string, SourceAdapterFactory>
     */
    private function adapterFactories(Application $app): array
    {
        $factories = [];

        if ($app->environment(['local', 'testing'])) {
            $factories[FakeSourceAdapter::SOURCE_CODE] = $app->make(FakeSourceAdapterFactory::class);
        }

        return $factories;
    }
}
