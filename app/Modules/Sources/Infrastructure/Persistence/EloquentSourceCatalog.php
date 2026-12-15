<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Infrastructure\Models\Source;

final readonly class EloquentSourceCatalog implements SourceCatalog
{
    public function __construct(private SourcePolicyMapper $mapper) {}

    public function all(): array
    {
        return array_values(Source::query()
            ->with('openPolicy')
            ->orderBy('name')
            ->orderBy('code')
            ->get()
            ->map(fn (Source $source): SourceOverview => $this->toOverview($source))
            ->all());
    }

    public function find(string $sourceCode): ?SourceOverview
    {
        $source = Source::query()->with('openPolicy')->where('code', $sourceCode)->first();

        return $source === null ? null : $this->toOverview($source);
    }

    private function toOverview(Source $source): SourceOverview
    {
        $policy = $source->openPolicy;

        return new SourceOverview(
            id: $source->id,
            code: $source->code,
            name: $source->name,
            baseUrl: $source->base_url,
            enabled: $source->enabled,
            health: SourceHealth::tryFrom($source->health_status) ?? SourceHealth::Unknown,
            policy: $policy === null ? null : $this->mapper->toDomain($source, $policy),
            circuit: $this->mapper->circuitOf($source),
        );
    }
}
