<?php

namespace App\Modules\Taxonomy\Infrastructure\Persistence;

use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use App\Shared\Clock\Clock;
use Carbon\CarbonImmutable;

/**
 * Term ids and references from an in-memory map loaded once per process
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

    /**
     * @var array<string, TermRef>|null term reference by term id
     */
    private ?array $byId = null;

    /**
     * @var array<string, list<TermRef>>|null active term references by type value
     */
    private ?array $activeByType = null;

    /**
     * @var array<string, string|null>|null parent term id by term id
     */
    private ?array $parentById = null;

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

    public function termsByIds(array $ids): array
    {
        $uniqueIds = array_values(array_unique(array_filter(
            $ids,
            static fn (string $id): bool => $id !== '',
        )));

        if ($uniqueIds === []) {
            return [];
        }

        $this->ensureLoaded();
        assert($this->byId !== null);

        $missing = false;

        foreach ($uniqueIds as $id) {
            if (! isset($this->byId[$id])) {
                $missing = true;
                break;
            }
        }

        if ($missing) {
            $this->reloadAfterMiss();
        }

        $matched = [];

        foreach ($uniqueIds as $id) {
            if (isset($this->byId[$id])) {
                $matched[$id] = $this->byId[$id];
            }
        }

        return $matched;
    }

    public function ancestorCodes(array $ids): array
    {
        $uniqueIds = array_values(array_unique(array_filter(
            $ids,
            static fn (string $id): bool => $id !== '',
        )));

        if ($uniqueIds === []) {
            return [];
        }

        $this->ensureLoaded();
        assert($this->byId !== null && $this->parentById !== null);

        foreach ($uniqueIds as $id) {
            if (! isset($this->byId[$id])) {
                $this->reloadAfterMiss();
                break;
            }
        }

        $chains = [];

        foreach ($uniqueIds as $id) {
            if (! isset($this->byId[$id])) {
                continue;
            }

            $chains[$id] = $this->chainOf($id);
        }

        return $chains;
    }

    /**
     * @return list<string> ancestor codes, nearest first; a cycle in the data stops the walk
     */
    private function chainOf(string $id): array
    {
        assert($this->byId !== null && $this->parentById !== null);

        $codes = [];
        $seen = [$id => true];
        $parentId = $this->parentById[$id] ?? null;

        while ($parentId !== null && ! isset($seen[$parentId]) && isset($this->byId[$parentId])) {
            $seen[$parentId] = true;
            $codes[] = $this->byId[$parentId]->code;
            $parentId = $this->parentById[$parentId] ?? null;
        }

        return $codes;
    }

    public function termsOfType(TaxonomyType $type): array
    {
        $this->ensureLoaded();
        assert($this->activeByType !== null);

        if (($this->activeByType[$type->value] ?? []) === []) {
            $this->reloadAfterMiss();
        }

        return $this->activeByType[$type->value] ?? [];
    }

    private function ensureLoaded(): void
    {
        if ($this->ids === null) {
            $this->load();
        }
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
        $byId = [];
        $activeByType = [];
        $parentById = [];

        $records = TaxonomyTermRecord::query()
            ->orderBy('display_name')
            ->orderBy('code')
            ->get(['id', 'type', 'code', 'display_name', 'active', 'parent_id']);

        foreach ($records as $term) {
            $ids[$term->type->value.'|'.$term->code] = $term->id;

            $ref = new TermRef($term->type, $term->code, $term->display_name);
            $byId[$term->id] = $ref;
            $parentById[$term->id] = $term->parent_id;

            if ($term->active) {
                $activeByType[$term->type->value][] = $ref;
            }
        }

        $this->loadedAt = $this->clock->now();
        $this->byId = $byId;
        $this->parentById = $parentById;
        $this->activeByType = $activeByType;

        return $this->ids = $ids;
    }
}
