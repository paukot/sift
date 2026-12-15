<?php

namespace Tests\Feature\Taxonomy;

use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Application\Contracts\NormalizesListingFacets;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\SyncTaxonomyDictionary;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyAliasRecord;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyVersionRecord;
use App\Shared\Clock\Clock;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Support\FrozenClock;
use Tests\Support\RunsArtisanCommands;
use Tests\Support\TaxonomyFixtures;
use Tests\TestCase;

class SyncTaxonomyDictionaryTest extends TestCase
{
    use RefreshDatabase, RunsArtisanCommands;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function useDefinition(array $definition): void
    {
        $this->app->instance(DictionarySource::class, TaxonomyFixtures::sourceFor($definition));
    }

    public function test_the_first_sync_activates_version_one_with_every_term_and_alias(): void
    {
        $dictionary = TaxonomyFixtures::dictionary();

        $result = $this->app->make(SyncTaxonomyDictionary::class)();

        $this->assertTrue($result->changed);
        $this->assertSame(1, $result->version);
        $this->assertSame($dictionary->contentHash(), $result->contentHash);
        $this->assertSame(1, TaxonomyVersionRecord::query()->count());

        $version = TaxonomyVersionRecord::query()->firstOrFail();
        $this->assertSame('active', $version->status);
        $this->assertSame('core', $version->bundle);
        $this->assertSame($dictionary->contentHash(), $version->content_hash);
        $this->assertSame('Dictionary core-2', $version->notes);
        $this->assertEquals($this->clock->now(), $version->activated_at);

        $this->assertSame(count($dictionary->terms()), TaxonomyTermRecord::query()->count());
        $this->assertSame(count($dictionary->aliases()), TaxonomyAliasRecord::query()->where('version_id', $version->id)->count());
    }

    public function test_terms_aliases_and_parents_are_materialised_faithfully(): void
    {
        $this->app->make(SyncTaxonomyDictionary::class)();

        $laravel = TaxonomyTermRecord::query()->where('type', 'technology')->where('code', 'laravel')->firstOrFail();
        $php = TaxonomyTermRecord::query()->where('type', 'technology')->where('code', 'php')->firstOrFail();
        $this->assertSame($php->id, $laravel->parent_id);
        $this->assertSame('Laravel', $laravel->display_name);

        $ts = TaxonomyAliasRecord::query()->where('normalized_alias', 'ts')->firstOrFail();
        $this->assertSame('typescript', $ts->term()->firstOrFail()->code);
        $this->assertSame('technology_field', $ts->context?->value);
        $this->assertSame('exact_phrase', $ts->match_mode->value);

        $crm = TaxonomyAliasRecord::query()->where('normalized_alias', 'crm')->firstOrFail();
        $this->assertSame('just_join_it', $crm->source_scope);

        $this->assertSame('Kraków', TaxonomyTermRecord::query()->where('code', 'krakow')->firstOrFail()->display_name);
        $this->assertSame(0, TaxonomyAliasRecord::query()->where('normalized_alias', '')->count());
    }

    public function test_syncing_twice_leaves_exactly_one_active_version_and_changes_nothing(): void
    {
        $first = $this->app->make(SyncTaxonomyDictionary::class)();
        $termIds = TaxonomyTermRecord::query()->orderBy('type')->orderBy('code')->pluck('id')->all();
        $aliasCount = TaxonomyAliasRecord::query()->count();

        $second = $this->app->make(SyncTaxonomyDictionary::class)();

        $this->assertFalse($second->changed);
        $this->assertSame($first->version, $second->version);
        $this->assertSame(1, TaxonomyVersionRecord::query()->count());
        $this->assertSame(1, TaxonomyVersionRecord::query()->where('status', 'active')->count());
        $this->assertSame($termIds, TaxonomyTermRecord::query()->orderBy('type')->orderBy('code')->pluck('id')->all());
        $this->assertSame($aliasCount, TaxonomyAliasRecord::query()->count());
    }

    public function test_the_artisan_command_is_idempotent(): void
    {
        $this->command('taxonomy:sync')->expectsOutputToContain('Activated core dictionary core-2')->assertSuccessful();
        $this->command('taxonomy:sync')->expectsOutputToContain('Unchanged: core dictionary core-2')->assertSuccessful();

        $this->assertSame(1, TaxonomyVersionRecord::query()->count());
        $this->assertSame(1, TaxonomyVersionRecord::query()->where('status', 'active')->count());
    }

    public function test_a_changed_dictionary_activates_a_new_version_and_retires_the_old_one(): void
    {
        $this->app->make(SyncTaxonomyDictionary::class)();
        $phpId = TaxonomyTermRecord::query()->where('code', 'php')->firstOrFail()->id;
        $firstVersion = TaxonomyVersionRecord::query()->firstOrFail();
        $firstAliasCount = TaxonomyAliasRecord::query()->count();

        $definition = TaxonomyFixtures::definition();
        $definition['version'] = 'core-3';
        $definition['terms']['technology']['php']['aliases']['any'][] = 'php-lang';
        $definition['terms']['technology']['php']['name'] = 'PHP (language)';
        $this->useDefinition($definition);

        $this->clock->travelTo('2026-12-12 09:30:00');
        $result = $this->app->make(SyncTaxonomyDictionary::class)();

        $this->assertTrue($result->changed);
        $this->assertSame(2, $result->version);
        $this->assertSame(2, TaxonomyVersionRecord::query()->count());
        $this->assertSame(1, TaxonomyVersionRecord::query()->where('status', 'active')->count());
        $this->assertSame('retired', $firstVersion->fresh()?->status);

        $active = TaxonomyVersionRecord::query()->where('status', 'active')->firstOrFail();
        $this->assertSame(2, $active->version);
        $this->assertSame('Dictionary core-3', $active->notes);
        $this->assertEquals($this->clock->now(), $active->activated_at);

        // Term ids are stable; the display name follows the dictionary.
        $php = TaxonomyTermRecord::query()->where('code', 'php')->firstOrFail();
        $this->assertSame($phpId, $php->id);
        $this->assertSame('PHP (language)', $php->display_name);
        $this->assertSame(count($definition['terms']['technology']) + 0, TaxonomyTermRecord::query()->where('type', 'technology')->count());

        // Aliases are rewritten for the new version; the old version stays inspectable.
        $this->assertSame($firstAliasCount, TaxonomyAliasRecord::query()->where('version_id', $firstVersion->id)->count());
        $this->assertSame($firstAliasCount + 1, TaxonomyAliasRecord::query()->where('version_id', $active->id)->count());
        $this->assertTrue(TaxonomyAliasRecord::query()->where('version_id', $active->id)->where('normalized_alias', 'php lang')->exists());
        $this->assertFalse(TaxonomyAliasRecord::query()->where('version_id', $firstVersion->id)->where('normalized_alias', 'php lang')->exists());
    }

    public function test_syncing_the_changed_dictionary_twice_does_not_add_another_version(): void
    {
        $this->app->make(SyncTaxonomyDictionary::class)();

        $definition = TaxonomyFixtures::definition();
        $definition['version'] = 'core-3';
        $this->useDefinition($definition);

        $this->app->make(SyncTaxonomyDictionary::class)();
        $second = $this->app->make(SyncTaxonomyDictionary::class)();

        $this->assertFalse($second->changed);
        $this->assertSame(2, TaxonomyVersionRecord::query()->count());
    }

    public function test_a_term_dropped_from_the_dictionary_is_deactivated_not_deleted(): void
    {
        $this->app->make(SyncTaxonomyDictionary::class)();

        $definition = TaxonomyFixtures::definition();
        $definition['version'] = 'core-3';
        unset($definition['terms']['technology']['grpc']);
        $this->useDefinition($definition);

        $this->app->make(SyncTaxonomyDictionary::class)();

        $grpc = TaxonomyTermRecord::query()->where('type', 'technology')->where('code', 'grpc')->firstOrFail();
        $this->assertFalse($grpc->active);
        $this->assertFalse(TaxonomyAliasRecord::query()->where('version_id', TaxonomyVersionRecord::query()->where('status', 'active')->firstOrFail()->id)->where('term_id', $grpc->id)->exists());

        $this->useDefinition(TaxonomyFixtures::definition());
        $this->app->make(SyncTaxonomyDictionary::class)();

        $this->assertTrue($grpc->fresh()?->active);
    }

    public function test_a_dictionary_with_colliding_aliases_is_refused_and_nothing_is_written(): void
    {
        $definition = TaxonomyFixtures::definition();
        $definition['terms']['technology']['typescript']['aliases']['any'][] = 'php';
        $this->useDefinition($definition);

        try {
            $this->app->make(SyncTaxonomyDictionary::class)();
            $this->fail('Expected the collision to be refused');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('colliding aliases', $exception->getMessage());
        }

        $this->assertSame(0, TaxonomyVersionRecord::query()->count());
        $this->assertSame(0, TaxonomyTermRecord::query()->count());
        $this->assertSame(0, TaxonomyAliasRecord::query()->count());
    }

    public function test_the_command_reports_a_refused_dictionary(): void
    {
        $definition = TaxonomyFixtures::definition();
        $definition['terms']['technology']['typescript']['aliases']['any'][] = 'php';
        $this->useDefinition($definition);

        $this->command('taxonomy:sync')->expectsOutputToContain('colliding aliases')->assertFailed();
    }

    public function test_the_database_allows_only_one_active_version_per_bundle(): void
    {
        TaxonomyVersionRecord::factory()->active()->create(['bundle' => 'core', 'version' => 1]);

        $this->expectException(QueryException::class);

        TaxonomyVersionRecord::factory()->active()->create(['bundle' => 'core', 'version' => 2]);
    }

    public function test_the_database_allows_one_active_version_for_each_bundle_and_many_retired(): void
    {
        TaxonomyVersionRecord::factory()->active()->create(['bundle' => 'core', 'version' => 1]);
        TaxonomyVersionRecord::factory()->active()->create(['bundle' => 'other', 'version' => 1]);
        TaxonomyVersionRecord::factory()->count(2)->create(['bundle' => 'core']);

        $this->assertSame(4, TaxonomyVersionRecord::query()->count());
    }

    public function test_the_database_rejects_a_duplicate_term(): void
    {
        TaxonomyTermRecord::factory()->create(['type' => TaxonomyType::Role, 'code' => 'backend']);

        // The same code under another type is a different term.
        TaxonomyTermRecord::factory()->create(['type' => TaxonomyType::Contract, 'code' => 'backend']);

        $this->expectException(QueryException::class);

        TaxonomyTermRecord::factory()->create(['type' => TaxonomyType::Role, 'code' => 'backend']);
    }

    public function test_the_database_rejects_an_unknown_term_type(): void
    {
        $this->expectException(QueryException::class);

        TaxonomyTermRecord::query()->insert(['id' => (string) Str::uuid(), 'type' => 'mystery', 'code' => 'x', 'display_name' => 'X', 'active' => true]);
    }

    public function test_the_seeder_materialises_the_dictionary_and_is_repeatable(): void
    {
        $this->seed(TaxonomySeeder::class);
        $this->seed(TaxonomySeeder::class);

        $this->assertSame(1, TaxonomyVersionRecord::query()->count());
        $this->assertTrue(TaxonomyTermRecord::query()->where('code', 'php')->exists());
    }

    public function test_the_database_seeder_includes_the_taxonomy(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, TaxonomyVersionRecord::query()->where('status', 'active')->count());
    }

    public function test_the_term_lookup_returns_ids_by_type_and_code_and_never_creates_terms(): void
    {
        $this->app->make(SyncTaxonomyDictionary::class)();
        $lookup = $this->app->make(TaxonomyTermLookup::class);
        $termCount = TaxonomyTermRecord::query()->count();

        $php = TaxonomyTermRecord::query()->where('type', 'technology')->where('code', 'php')->firstOrFail();

        $this->assertSame($php->id, $lookup->termId(TaxonomyType::Technology, 'php'));
        $this->assertNull($lookup->termId(TaxonomyType::Role, 'php'));
        $this->assertNull($lookup->termId(TaxonomyType::Technology, 'cobol'));
        $this->assertSame(
            ['php' => $php->id, 'laravel' => TaxonomyTermRecord::query()->where('code', 'laravel')->firstOrFail()->id],
            $lookup->termIds(TaxonomyType::Technology, ['php', 'laravel', 'cobol']),
        );
        $this->assertSame($termCount, TaxonomyTermRecord::query()->count());
    }

    public function test_the_term_lookup_caches_in_memory_and_reloads_a_miss_at_most_once_a_minute(): void
    {
        $this->app->make(SyncTaxonomyDictionary::class)();
        $lookup = $this->app->make(TaxonomyTermLookup::class);

        $this->assertNotNull($lookup->termId(TaxonomyType::Technology, 'php'));

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        // Cached hits run no query.
        $lookup->termId(TaxonomyType::Technology, 'php');
        $lookup->termId(TaxonomyType::Technology, 'laravel');
        $this->assertSame(0, $queries);

        // A term that appears after the cache was loaded is not seen within a minute...
        $added = TaxonomyTermRecord::factory()->ofType(TaxonomyType::Technology)->create(['code' => 'brand-new']);
        $queries = 0;
        $this->assertNull($lookup->termId(TaxonomyType::Technology, 'brand-new'));
        $this->assertNull($lookup->termId(TaxonomyType::Technology, 'brand-new'));
        $this->assertSame(0, $queries);

        // ...and is picked up by one reload after the interval.
        $this->clock->travelTo('2026-12-11 12:01:01');
        $this->assertSame($added->id, $lookup->termId(TaxonomyType::Technology, 'brand-new'));
        $this->assertSame(1, $queries);
    }

    public function test_the_normalizer_does_not_query_the_database(): void
    {
        $normalizer = $this->app->make(NormalizesListingFacets::class);

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $facets = $normalizer->normalize(TaxonomyFixtures::raw('Senior PHP Developer', technology: ['PHP', 'TS'], location: ['Warsaw']));

        $this->assertSame(['php', 'typescript'], $facets->technologyCodes());
        $this->assertSame(0, $queries);
    }

    public function test_the_container_resolves_the_normalizer_singleton_and_dictionary_once(): void
    {
        $this->assertSame(
            $this->app->make(DictionarySource::class)->current(),
            $this->app->make(DictionarySource::class)->current(),
        );
        $this->assertSame(
            $this->app->make(NormalizesListingFacets::class),
            $this->app->make(NormalizesListingFacets::class),
        );
    }
}
