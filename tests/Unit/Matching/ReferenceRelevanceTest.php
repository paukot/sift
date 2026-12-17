<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\InputTerm;
use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Domain\ReferenceProfile;
use App\Modules\Matching\Domain\ReferenceRelevance;
use App\Modules\Matching\Domain\TermLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReferenceRelevanceTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private static function preset(array $overrides = []): PresetConfiguration
    {
        return (new PresetConfigurationParser)->parse(array_replace([
            'name' => 'PHP backend',
            'titleIncludeAny' => ['PHP', 'Laravel'],
            'titleExcludeAny' => ['WordPress'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['postgresql']],
            'seniority' => ['mid', 'senior'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], $overrides));
    }

    private static function term(string $code, string ...$ancestors): InputTerm
    {
        return new InputTerm($code, TermLevel::Mentioned, array_values($ancestors));
    }

    /**
     * @return iterable<string, array{ReferenceProfile, int}>
     */
    public static function profiles(): iterable
    {
        yield 'nothing known' => [new ReferenceProfile(''), 0];
        yield 'a title phrase' => [new ReferenceProfile('Backend PHP Engineer'), ReferenceRelevance::TITLE_HIT];
        yield 'a title phrase must be a whole word' => [new ReferenceProfile('PHPStorm trainer'), 0];
        yield 'a skill the preset requires' => [new ReferenceProfile('Engineer', [self::term('php')]), ReferenceRelevance::SKILL_HIT];
        yield 'a child term covers its parent' => [new ReferenceProfile('Engineer', [self::term('php-8', 'php')]), ReferenceRelevance::SKILL_HIT];
        yield 'a preferred skill' => [new ReferenceProfile('Engineer', [self::term('postgresql')]), ReferenceRelevance::SKILL_HIT];
        yield 'a wanted seniority' => [new ReferenceProfile('Engineer', [], ['senior']), ReferenceRelevance::SENIORITY_HIT];
        yield 'everything at once' => [new ReferenceProfile('Senior PHP Developer', [self::term('laravel', 'php')], ['senior']), 100];
        yield 'an excluded title phrase subtracts' => [new ReferenceProfile('WordPress PHP Developer', [self::term('php')]), ReferenceRelevance::TITLE_HIT + ReferenceRelevance::SKILL_HIT - ReferenceRelevance::TITLE_EXCLUDED];
        yield 'the score never drops below zero' => [new ReferenceProfile('WordPress designer'), 0];
    }

    #[DataProvider('profiles')]
    public function test_a_reference_scores_by_its_title_skills_and_seniority(ReferenceProfile $profile, int $expected): void
    {
        $this->assertSame($expected, ReferenceRelevance::score($profile, [self::preset()]));
    }

    public function test_the_best_preset_decides(): void
    {
        $profile = new ReferenceProfile('Playwright QA Engineer', [self::term('playwright')]);
        $qa = self::preset(['name' => 'QA', 'titleIncludeAny' => ['QA'], 'titleExcludeAny' => [], 'skills' => ['requiredAny' => ['playwright']]]);

        $this->assertSame(0, ReferenceRelevance::score($profile, [self::preset()]));
        $this->assertSame(ReferenceRelevance::TITLE_HIT + ReferenceRelevance::SKILL_HIT, ReferenceRelevance::score($profile, [self::preset(), $qa]));
    }

    public function test_with_no_preset_every_reference_scores_zero(): void
    {
        $this->assertSame(0, ReferenceRelevance::score(new ReferenceProfile('Senior PHP Developer', [self::term('php')], ['senior']), []));
    }
}
