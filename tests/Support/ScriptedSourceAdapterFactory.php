<?php

namespace Tests\Support;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;

final readonly class ScriptedSourceAdapterFactory implements SourceAdapterFactory
{
    public function __construct(private SourceAdapter $adapter) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        return $this->adapter;
    }
}
