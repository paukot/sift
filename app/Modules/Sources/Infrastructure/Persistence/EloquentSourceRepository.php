<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\UnknownSource;
use App\Modules\Sources\Infrastructure\Models\Source;

final class EloquentSourceRepository implements SourceRepository
{
    public function setEnabled(string $sourceCode, bool $enabled): void
    {
        $source = Source::query()->where('code', $sourceCode)->first()
            ?? throw UnknownSource::withCode($sourceCode);

        $source->enabled = $enabled;
        $source->save();
    }
}
