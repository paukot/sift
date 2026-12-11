<?php

namespace Tests\Unit\Taxonomy;

use App\Modules\Taxonomy\Domain\AliasMatcher;
use App\Modules\Taxonomy\Domain\DictionaryFactory;
use App\Modules\Taxonomy\Domain\MatchContext;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use PHPUnit\Framework\TestCase;

class AliasMatcherTest extends TestCase
{
    private function matcher(): AliasMatcher
    {
        $definition = [
            'bundle' => 'test',
            'version' => 'test-1',
            'terms' => [
                'technology' => [
                    'php' => ['name' => 'PHP', 'aliases' => ['any' => ['php', 'php 8']]],
                    'phpunit' => ['name' => 'PHPUnit', 'aliases' => ['any' => ['phpunit']]],
                    'java' => ['name' => 'Java', 'aliases' => ['any' => ['java']]],
                    'javascript' => ['name' => 'JavaScript', 'aliases' => ['any' => ['java script', 'javascript']]],
                    'typescript' => ['name' => 'TypeScript', 'aliases' => ['any' => [['ts', 'context' => 'technology_field']]]],
                    'cicd' => ['name' => 'CI/CD', 'aliases' => ['any' => ['ci/cd']]],
                    'dotnet' => ['name' => '.NET', 'aliases' => ['any' => ['.net', 'asp.net']]],
                    'jji-only' => ['name' => 'Scoped', 'aliases' => ['any' => [['scoped', 'scope' => 'just_join_it']]]],
                ],
                'work_mode' => [
                    'remote' => ['name' => 'Remote', 'aliases' => ['any' => [['praca zdalna', 'mode' => 'token']]]],
                ],
            ],
        ];

        return new AliasMatcher((new DictionaryFactory)->fromDefinition($definition));
    }

    /**
     * @return list<string>
     */
    private function codes(string $text, MatchContext $context = MatchContext::TechnologyField, ?string $source = null, TaxonomyType $type = TaxonomyType::Technology): array
    {
        return $this->matcher()->match($type, $text, $context, $source)->termCodes();
    }

    public function test_it_matches_on_token_boundaries_only(): void
    {
        $this->assertSame(['php'], $this->codes('PHP'));
        $this->assertSame(['phpunit'], $this->codes('PHPUnit'));
        $this->assertSame([], $this->codes('phpx'));
        $this->assertSame(['php', 'phpunit'], $this->codes('PHP, PHPUnit'));
    }

    public function test_it_prefers_the_longest_phrase_and_consumes_its_tokens(): void
    {
        $this->assertSame(['javascript'], $this->codes('Java Script'));
        $this->assertSame(['java'], $this->codes('Java Developer'));
        $this->assertSame(['php'], $this->codes('PHP 8'));
    }

    public function test_it_keeps_the_order_of_appearance(): void
    {
        $this->assertSame(['java', 'php'], $this->codes('Java and PHP'));
        $this->assertSame(['php', 'java'], $this->codes('PHP and Java'));
    }

    public function test_it_handles_punctuation_inside_aliases(): void
    {
        $this->assertSame(['cicd'], $this->codes('CI/CD pipelines'));
        $this->assertSame(['dotnet'], $this->codes('ASP.NET'));
        $this->assertSame(['dotnet'], $this->codes('.NET'));
    }

    public function test_a_context_alias_applies_only_in_its_context(): void
    {
        $matcher = $this->matcher();

        $this->assertSame(['typescript'], $matcher->match(TaxonomyType::Technology, 'TS', MatchContext::TechnologyField)->termCodes());

        $title = $matcher->match(TaxonomyType::Technology, 'TS Developer', MatchContext::Title);
        $this->assertSame([], $title->termCodes());
        $this->assertSame(['ts'], $title->skippedAliases);
    }

    public function test_a_source_scoped_alias_applies_only_to_its_source_and_is_not_reported_as_skipped(): void
    {
        $matcher = $this->matcher();

        $this->assertSame(['jji-only'], $matcher->match(TaxonomyType::Technology, 'scoped', MatchContext::TechnologyField, 'just_join_it')->termCodes());

        $other = $matcher->match(TaxonomyType::Technology, 'scoped', MatchContext::TechnologyField, 'bulldogjob');
        $this->assertSame([], $other->termCodes());
        $this->assertSame([], $other->skippedAliases);
    }

    public function test_token_aliases_match_in_any_order(): void
    {
        $this->assertSame(['remote'], $this->codes('Praca zdalna', MatchContext::WorkModeLabel, null, TaxonomyType::WorkMode));
        $this->assertSame(['remote'], $this->codes('zdalna, praca', MatchContext::WorkModeLabel, null, TaxonomyType::WorkMode));
        $this->assertSame([], $this->codes('praca', MatchContext::WorkModeLabel, null, TaxonomyType::WorkMode));
    }

    public function test_it_reports_whether_an_alias_covers_the_whole_label(): void
    {
        $matcher = $this->matcher();

        $whole = $matcher->match(TaxonomyType::Technology, 'PHP', MatchContext::TechnologyField);
        $part = $matcher->match(TaxonomyType::Technology, 'PHP developer', MatchContext::TechnologyField);

        $this->assertTrue($whole->matches[0]->coversWholeLabel);
        $this->assertFalse($part->matches[0]->coversWholeLabel);
    }

    public function test_it_is_deterministic(): void
    {
        $first = $this->matcher()->match(TaxonomyType::Technology, 'PHP, Java, TS, CI/CD', MatchContext::TechnologyField);
        $second = $this->matcher()->match(TaxonomyType::Technology, 'PHP, Java, TS, CI/CD', MatchContext::TechnologyField);

        $this->assertEquals($first, $second);
    }
}
