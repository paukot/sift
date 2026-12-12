<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\UnknownSource;
use App\Modules\Sources\Infrastructure\Models\Source;

final class EloquentSourceRepository implements SourceRepository
{
    public function setEnabled(string $sourceCode, bool $enabled): void
    {
        $source = $this->find($sourceCode);

        $source->enabled = $enabled;
        $source->save();
    }

    public function identityOf(string $sourceCode): ?SourceIdentity
    {
        $source = Source::query()->where('code', $sourceCode)->first();

        return $source === null ? null : new SourceIdentity($source->id, $source->code);
    }

    public function identityById(string $sourceId): ?SourceIdentity
    {
        $source = Source::query()->find($sourceId);

        return $source === null ? null : new SourceIdentity($source->id, $source->code);
    }

    public function enabledSourceCodes(): array
    {
        return array_values(Source::query()->where('enabled', true)->orderBy('code')->pluck('code')->all());
    }

    public function setHealth(string $sourceCode, SourceHealth $health): void
    {
        $source = $this->find($sourceCode);

        $source->health_status = $health->value;
        $source->save();
    }

    public function healthOf(string $sourceCode): SourceHealth
    {
        return SourceHealth::tryFrom($this->find($sourceCode)->health_status) ?? SourceHealth::Unknown;
    }

    private function find(string $sourceCode): Source
    {
        return Source::query()->where('code', $sourceCode)->first()
            ?? throw UnknownSource::withCode($sourceCode);
    }
}
