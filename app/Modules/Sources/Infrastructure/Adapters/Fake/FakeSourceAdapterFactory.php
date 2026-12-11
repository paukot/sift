<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Fake;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Shared\Clock\Clock;

/**
 * The fake adapter needs no network, so it ignores the client it is handed.
 */
final readonly class FakeSourceAdapterFactory implements SourceAdapterFactory
{
    public function __construct(private Clock $clock) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        return new FakeSourceAdapter($this->clock);
    }
}
