<?php

namespace App\Modules\Taxonomy\Infrastructure\Persistence;

use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use App\Shared\Clock\Clock;
use Carbon\CarbonImmutable;

/**
 * Term ids by (type, code) from an in-memory map loaded once per process
 * (about two hundred rows). A miss reloads the map at most once a minute, so a
 * worker that started before `taxonomy:sync` still finds new terms without a
 * query per unknown code. Term ids never change for a (type, code).
 */
final class EloquentTaxonomyTermLookup implements TaxonomyTermLookup
{
    private const RELOAD_INTERVAL_SECONDS = 60;

    /**
     * @var array<string, string>|null term id by "type|code"
     */
    private ?array $ids = null;

    private ?CarbonImmutable $loadedAt = null;

    public function __construct(private readonly Clock $clock) {}

    public function termId(TaxonomyType $type, string $code): ?string
    {
        $key = $type->value.'|'.$code;

        return $this->ids()[$key] ?? $this->reloadAfterMiss()[$key] ?? null;
    }

    public function termIds(TaxonomyType $type, array $codes): array
    {
        $found = [];

        foreach ($codes as $code) {
            $id = $this->termId($type, $code);

            if ($id !== null) {
                $found[$code] = $id;
            }
        }

        return $found;
    }

    /**
     * @return array<string, string>
     */
    private function ids(): array
    {
        return $this->ids ?? $this->load();
    }

    /**
     * @return array<string, string>
     */
    private function reloadAfterMiss(): array
    {
        $now = $this->clock->now();

        if ($this->loadedAt !== null && $this->loadedAt->diffInSeconds($now, true) < self::RELOAD_INTERVAL_SECONDS) {
            return $this->ids();
        }

        return $this->load();
    }

    /**
     * @return array<string, string>
     */
    private function load(): array
    {
        $ids = [];

        foreach (TaxonomyTermRecord::query()->get(['id', 'type', 'code']) as $term) {
            $ids[$term->type->value.'|'.$term->code] = $term->id;
        }

        $this->loadedAt = $this->clock->now();

        return $this->ids = $ids;
    }
}
