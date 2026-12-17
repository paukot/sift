<?php

namespace Tests\Unit\Taxonomy;

use App\Modules\Taxonomy\Domain\Dictionary;
use App\Modules\Taxonomy\Domain\DictionaryFactory;
use App\Modules\Taxonomy\Domain\DictionaryTerm;
use App\Modules\Taxonomy\Domain\MatchContext;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Domain\TextNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\TaxonomyFixtures;

class DictionaryIntegrityTest extends TestCase
{
    /**
     * Pinned hash of dictionary core-3. A failing assertion here means the
     * dictionary content changed: bump the dictionary `version`, rename the
     * file (and CodeDictionarySource::DEFINITION_FILE), bump
     * ListingFacetNormalizer::NORMALIZER_VERSION when matching behaviour
     * changed, and pin the new hash.
     */
    private const CORE_2_HASH = '58a2dcaac175ce8b72ab40befd368bdee0431fbd97527cdf8ec43a30e8fd123a';

    public function test_the_dictionary_content_is_pinned_to_its_version(): void
    {
        $dictionary = TaxonomyFixtures::dictionary();

        $this->assertSame('core-3', $dictionary->version);
        $this->assertSame(
            self::CORE_2_HASH,
            $dictionary->contentHash(),
            'The dictionary content changed without a version bump (see the docblock of this test).',
        );
    }

    public function test_no_two_aliases_collide(): void
    {
        $this->assertSame([], TaxonomyFixtures::dictionary()->collisions());
    }

    public function test_every_alias_has_a_non_empty_normalized_form_that_matches_its_tokens(): void
    {
        $normalizer = new TextNormalizer;

        foreach (TaxonomyFixtures::dictionary()->aliases() as $alias) {
            $this->assertNotSame('', $alias->normalizedAlias, 'Alias "'.$alias->alias.'" normalizes to nothing');
            $this->assertSame($normalizer->forMatching($alias->alias), $alias->normalizedAlias);
            $this->assertSame(explode(' ', $alias->normalizedAlias), $alias->tokens);
        }
    }

    public function test_every_alias_points_at_an_existing_term_of_its_type(): void
    {
        $dictionary = TaxonomyFixtures::dictionary();

        foreach ($dictionary->aliases() as $alias) {
            $this->assertNotNull($dictionary->term($alias->type, $alias->termCode), $alias->alias.' -> '.$alias->termCode);
        }
    }

    public function test_every_term_has_at_least_one_alias_and_codes_are_unique_per_type(): void
    {
        $dictionary = TaxonomyFixtures::dictionary();
        $withAliases = [];

        foreach ($dictionary->aliases() as $alias) {
            $withAliases[$alias->type->value.'|'.$alias->termCode] = true;
        }

        $keys = [];

        foreach ($dictionary->terms() as $term) {
            $this->assertArrayNotHasKey($term->key(), $keys, 'Duplicate term '.$term->key());
            $keys[$term->key()] = true;
            $this->assertArrayHasKey($term->key(), $withAliases, 'Term '.$term->key().' has no alias');
        }
    }

    public function test_the_required_families_are_present(): void
    {
        $dictionary = TaxonomyFixtures::dictionary();
        $codes = fn (TaxonomyType $type): array => array_values(array_map(
            fn (DictionaryTerm $term): string => $term->code,
            array_filter($dictionary->terms(), fn (DictionaryTerm $term): bool => $term->type === $type),
        ));

        $this->assertEqualsCanonicalizing(['intern', 'junior', 'mid', 'senior', 'lead', 'expert'], $codes(TaxonomyType::Seniority));
        $this->assertEqualsCanonicalizing(['remote', 'hybrid', 'onsite'], $codes(TaxonomyType::WorkMode));
        $this->assertEqualsCanonicalizing(['b2b', 'employment', 'mandate', 'specific_work', 'other'], $codes(TaxonomyType::Contract));
        $this->assertEqualsCanonicalizing(
            ['backend', 'frontend', 'fullstack', 'devops', 'qa', 'data', 'mobile', 'pm', 'architecture', 'security', 'ai-ml', 'analytics', 'support', 'ux', 'erp', 'game', 'other'],
            $codes(TaxonomyType::Role),
        );
        $this->assertGreaterThanOrEqual(80, count($codes(TaxonomyType::Technology)));

        foreach (['warszawa', 'krakow', 'wroclaw', 'gdansk', 'gdynia', 'sopot', 'poznan', 'lodz', 'katowice', 'szczecin', 'lublin', 'bialystok', 'bydgoszcz', 'rzeszow', 'zabrze', 'gliwice', 'opole', 'torun', 'kielce', 'olsztyn', 'remote'] as $city) {
            $this->assertContains($city, $codes(TaxonomyType::Location));
        }
    }

    public function test_the_ambiguous_aliases_are_context_gated(): void
    {
        $dictionary = TaxonomyFixtures::dictionary();

        foreach (['ts', 'go', 'c', 'r', 'rest', 'js', 'node', 'pest', 'spring', 'express', 'swift', 'dart'] as $ambiguous) {
            $aliases = $dictionary->phraseAliases(TaxonomyType::Technology, $ambiguous);

            $this->assertNotSame([], $aliases, $ambiguous);

            foreach ($aliases as $alias) {
                $this->assertSame(MatchContext::TechnologyField, $alias->context, '"'.$ambiguous.'" must only apply in a technology field');
            }
        }
    }

    public function test_the_content_hash_ignores_declaration_order_but_not_content(): void
    {
        $definition = TaxonomyFixtures::definition();
        $reordered = $definition;
        $reordered['terms']['seniority'] = array_reverse($definition['terms']['seniority'], true);

        $changed = $definition;
        $changed['terms']['technology']['php']['aliases']['any'][] = 'php-lang';

        $factory = new DictionaryFactory;
        $original = $factory->fromDefinition($definition);

        $this->assertSame($original->contentHash(), $factory->fromDefinition($reordered)->contentHash());
        $this->assertNotSame($original->contentHash(), $factory->fromDefinition($changed)->contentHash());
    }

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $terms
     */
    private function build(array $terms): Dictionary
    {
        return (new DictionaryFactory)->fromDefinition(['bundle' => 'test', 'version' => 'test-1', 'terms' => $terms]);
    }

    public function test_it_detects_an_alias_that_maps_to_two_terms(): void
    {
        $dictionary = $this->build(['technology' => [
            'typescript' => ['name' => 'TypeScript', 'aliases' => ['any' => ['ts']]],
            'tailscale' => ['name' => 'Tailscale', 'aliases' => ['any' => ['TS']]],
        ]]);

        $collisions = $dictionary->collisions();

        $this->assertCount(1, $collisions);
        $this->assertStringContainsString('maps to both', $collisions[0]);
    }

    public function test_it_detects_a_collision_between_a_plain_and_a_context_alias(): void
    {
        $dictionary = $this->build(['technology' => [
            'typescript' => ['name' => 'TypeScript', 'aliases' => ['any' => [['ts', 'context' => 'technology_field']]]],
            'tailscale' => ['name' => 'Tailscale', 'aliases' => ['any' => ['ts']]],
        ]]);

        $this->assertCount(1, $dictionary->collisions());
    }

    public function test_it_detects_an_exact_duplicate(): void
    {
        $dictionary = $this->build(['technology' => [
            'php' => ['name' => 'PHP', 'aliases' => ['en' => ['PHP'], 'pl' => ['php']]],
        ]]);

        $collisions = $dictionary->collisions();

        $this->assertCount(1, $collisions);
        $this->assertStringContainsString('duplicate', $collisions[0]);
    }

    public function test_different_contexts_scopes_and_types_do_not_collide(): void
    {
        $dictionary = $this->build([
            'technology' => [
                'go' => ['name' => 'Go', 'aliases' => ['any' => [['go', 'context' => 'technology_field']]]],
            ],
            'role' => [
                'backend' => ['name' => 'Backend', 'aliases' => ['any' => [['php', 'context' => 'board_category'], ['php', 'context' => 'title']]]],
                'other' => ['name' => 'Other', 'aliases' => ['any' => [['go', 'context' => 'board_category']]]],
            ],
            'location' => [
                'a' => ['name' => 'A', 'aliases' => ['any' => [['x', 'scope' => 'source_a']]]],
                'b' => ['name' => 'B', 'aliases' => ['any' => [['x', 'scope' => 'source_b']]]],
            ],
        ]);

        $this->assertSame([], $dictionary->collisions());
    }

    public function test_the_factory_rejects_malformed_definitions(): void
    {
        $cases = [
            'empty normalized alias' => ['technology' => ['x' => ['name' => 'X', 'aliases' => ['any' => ['  - / ']]]]],
            'unknown type' => ['mystery' => ['x' => ['name' => 'X', 'aliases' => []]]],
            'unknown context' => ['technology' => ['x' => ['name' => 'X', 'aliases' => ['any' => [['x', 'context' => 'nowhere']]]]]],
            'unknown mode' => ['technology' => ['x' => ['name' => 'X', 'aliases' => ['any' => [['x', 'mode' => 'regex']]]]]],
            'unknown language' => ['technology' => ['x' => ['name' => 'X', 'aliases' => ['de' => ['x']]]]],
            'unknown parent' => ['technology' => ['x' => ['name' => 'X', 'parent' => 'ghost', 'aliases' => ['any' => ['x']]]]],
            'confidence out of range' => ['technology' => ['x' => ['name' => 'X', 'aliases' => ['any' => [['x', 'confidence' => 101]]]]]],
            'missing name' => ['technology' => ['x' => ['aliases' => ['any' => ['x']]]]],
        ];

        foreach ($cases as $label => $terms) {
            try {
                $this->build($terms);
                $this->fail('Expected '.$label.' to be rejected');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
