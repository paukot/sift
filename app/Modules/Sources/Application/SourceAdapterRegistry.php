<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Domain\NoAdapterRegistered;

/**
 * Looks adapters up by source code. Every adapter is built around a client
 * bound to its own source, so adapters can only reach the network through the
 * policy gate. A code without an adapter is rejected.
 */
final readonly class SourceAdapterRegistry
{
    /**
     * @param  array<string, SourceAdapterFactory>  $factories  Keyed by source code.
     */
    public function __construct(
        private array $factories,
        private SourceHttpClientFactory $clients,
    ) {}

    public function has(string $sourceCode): bool
    {
        return isset($this->factories[$sourceCode]);
    }

    /**
     * @param  array<string, scalar|null>  $logContext  Run and correlation identifiers for log lines.
     * @param  RequestCounter|null  $counter  Counts the requests the adapter attempts through its client.
     * @param  bool  $ignorePollingWindow  True only for a run the admin asked for; see PolicyGate.
     *
     * @throws NoAdapterRegistered
     */
    public function adapterFor(string $sourceCode, array $logContext = [], ?RequestCounter $counter = null, bool $ignorePollingWindow = false): SourceAdapter
    {
        $factory = $this->factories[$sourceCode] ?? throw NoAdapterRegistered::forSource($sourceCode);

        $client = $this->clients->forSource($sourceCode, $logContext, null, $ignorePollingWindow);
        $adapter = $factory->make($counter === null ? $client : new CountingSourceHttpClient($client, $counter));
        $maxResponseBytes = $adapter->capabilities()->maxResponseBytes;

        if ($maxResponseBytes === null) {
            return $adapter;
        }

        $boundedClient = $this->clients->forSource($sourceCode, $logContext, $maxResponseBytes, $ignorePollingWindow);

        return $factory->make($counter === null ? $boundedClient : new CountingSourceHttpClient($boundedClient, $counter));
    }
}
