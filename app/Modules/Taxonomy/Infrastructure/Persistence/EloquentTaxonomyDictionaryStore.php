<?php

namespace App\Modules\Taxonomy\Infrastructure\Persistence;

use App\Modules\Taxonomy\Application\Contracts\TaxonomyDictionaryStore;
use App\Modules\Taxonomy\Application\Data\MaterialisedVersion;
use App\Modules\Taxonomy\Domain\Dictionary;
use App\Modules\Taxonomy\Domain\DictionaryTerm;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyAliasRecord;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyVersionRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentTaxonomyDictionaryStore implements TaxonomyDictionaryStore
{
    private const ALIAS_INSERT_CHUNK = 500;

    public function activeVersion(string $bundle): ?MaterialisedVersion
    {
        $record = TaxonomyVersionRecord::query()
            ->where('bundle', $bundle)
            ->where('status', TaxonomyVersionRecord::STATUS_ACTIVE)
            ->first();

        return $record === null ? null : $this->materialised($record);
    }

    public function activate(Dictionary $dictionary, CarbonImmutable $now): MaterialisedVersion
    {
        return DB::transaction(function () use ($dictionary, $now): MaterialisedVersion {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['taxonomy_sync:'.$dictionary->bundle]);

            $hash = $dictionary->contentHash();
            $previous = TaxonomyVersionRecord::query()
                ->where('bundle', $dictionary->bundle)
                ->where('status', TaxonomyVersionRecord::STATUS_ACTIVE)
                ->first();

            if ($previous !== null && $previous->content_hash === $hash) {
                return $this->materialised($previous);
            }

            $previous?->update(['status' => TaxonomyVersionRecord::STATUS_RETIRED]);

            $version = TaxonomyVersionRecord::query()->create([
                'bundle' => $dictionary->bundle,
                'version' => (int) TaxonomyVersionRecord::query()->where('bundle', $dictionary->bundle)->max('version') + 1,
                'status' => TaxonomyVersionRecord::STATUS_ACTIVE,
                'content_hash' => $hash,
                'notes' => 'Dictionary '.$dictionary->version,
                'created_at' => $now,
                'activated_at' => $now,
            ]);

            $termIds = $this->upsertTerms($dictionary);
            $this->writeAliases($dictionary, $version, $termIds);

            return $this->materialised($version);
        });
    }

    /**
     * @return array<string, string> term id by "type|code"
     */
    private function upsertTerms(Dictionary $dictionary): array
    {
        /** @var array<string, TaxonomyTermRecord> $existing */
        $existing = TaxonomyTermRecord::query()->get()->keyBy(fn (TaxonomyTermRecord $term): string => $term->type->value.'|'.$term->code)->all();
        $ids = [];
        $dictionaryTypes = [];

        foreach ($dictionary->terms() as $term) {
            $dictionaryTypes[$term->type->value] = true;
            $record = $existing[$term->key()] ?? null;

            if ($record === null) {
                $record = TaxonomyTermRecord::query()->create([
                    'type' => $term->type,
                    'code' => $term->code,
                    'display_name' => $term->displayName,
                    'active' => true,
                ]);
            } elseif ($record->display_name !== $term->displayName || ! $record->active) {
                $record->update(['display_name' => $term->displayName, 'active' => true]);
            }

            $ids[$term->key()] = $record->id;
            $existing[$term->key()] = $record;
        }

        foreach ($dictionary->terms() as $term) {
            $this->syncParent($term, $existing, $ids);
        }

        foreach ($existing as $key => $record) {
            if (! isset($ids[$key]) && isset($dictionaryTypes[$record->type->value]) && $record->active) {
                $record->update(['active' => false]);
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, TaxonomyTermRecord>  $records
     * @param  array<string, string>  $ids
     */
    private function syncParent(DictionaryTerm $term, array $records, array $ids): void
    {
        $parentId = $term->parentCode === null ? null : ($ids[$term->type->value.'|'.$term->parentCode] ?? null);
        $record = $records[$term->key()];

        if ($record->parent_id !== $parentId) {
            $record->update(['parent_id' => $parentId]);
        }
    }

    /**
     * @param  array<string, string>  $termIds
     */
    private function writeAliases(Dictionary $dictionary, TaxonomyVersionRecord $version, array $termIds): void
    {
        $rows = [];

        foreach ($dictionary->aliases() as $alias) {
            $rows[] = [
                'id' => Str::uuid7()->toString(),
                'term_id' => $termIds[$alias->type->value.'|'.$alias->termCode],
                'version_id' => $version->id,
                'alias' => $alias->alias,
                'normalized_alias' => $alias->normalizedAlias,
                'language' => $alias->language->value,
                'match_mode' => $alias->mode->value,
                'context' => $alias->context?->value,
                'source_scope' => $alias->scope,
                'confidence' => $alias->confidence,
            ];
        }

        foreach (array_chunk($rows, self::ALIAS_INSERT_CHUNK) as $chunk) {
            TaxonomyAliasRecord::query()->insert($chunk);
        }
    }

    private function materialised(TaxonomyVersionRecord $record): MaterialisedVersion
    {
        return new MaterialisedVersion($record->id, $record->version, $record->content_hash);
    }
}
