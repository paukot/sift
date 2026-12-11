<?php

namespace Tests\Support;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;

/**
 * Hands out one prepared adapter and keeps the client it was given, so a test
 * can make the adapter send requests through the counted, policy-enforcing client.
 */
final class ScriptedSourceAdapterFactory implements SourceAdapterFactory
{
    public ?SourceHttpClient $client = null;

    public function __construct(private readonly SourceAdapter $adapter) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        $this->client = $client;

        return $this->adapter;
    }
}
