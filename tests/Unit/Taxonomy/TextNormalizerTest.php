<?php

namespace Tests\Unit\Taxonomy;

use App\Modules\Taxonomy\Domain\TextNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function matchingForms(): array
    {
        return [
            'lowercases' => ['Senior PHP Developer', 'senior php developer'],
            'folds every Polish diacritic' => ['Zażółć gęślą jaźń', 'zazolc gesla jazn'],
            'folds upper case diacritics' => ['ŁÓDŹ ĄĆĘŃŚŻ', 'lodz acensz'],
            'city with diacritics' => ['Kraków', 'krakow'],
            'no-break space becomes a space' => ["23\u{00A0}000", '23 000'],
            'narrow no-break space becomes a space' => ["Mid\u{202F}level", 'mid level'],
            'zero-width space is removed' => ["Java\u{200B}Script", 'javascript'],
            'soft hyphen is removed' => ["Type\u{00AD}Script", 'typescript'],
            'hyphen and slash split words' => ['Full-Stack/DevOps', 'full stack devops'],
            'keeps csharp' => ['C#/.NET', 'c# .net'],
            'keeps cpp' => ['C++ Developer', 'c++ developer'],
            'keeps dotted names' => ['Node.js, Next.js', 'node.js next.js'],
            'drops trailing dots' => ['Developer.', 'developer'],
            'drops lone punctuation' => ['- , ( ) + #', ''],
            'collapses whitespace' => ["  many   \t spaces \n", 'many spaces'],
            'empty stays empty' => ['', ''],
            'fullwidth forms fold through NFKC' => ['ＰＨＰ', 'php'],
        ];
    }

    #[DataProvider('matchingForms')]
    public function test_matching_form(string $input, string $expected): void
    {
        $this->assertSame($expected, (new TextNormalizer)->forMatching($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function titles(): array
    {
        return [
            'polish gender marker' => ['Senior PHP Developer (k/m)', 'senior php developer'],
            'english gender marker' => ['Backend Engineer (m/f/d)', 'backend engineer'],
            'three-letter variant' => ['QA Engineer (f/m/x)', 'qa engineer'],
            'german variant' => ['Entwickler (m/w/d)', 'entwickler'],
            'pronouns' => ['React Developer (She/He/They)', 'react developer'],
            'pronouns in brackets' => ['React Developer [he/she]', 'react developer'],
            'all genders' => ['Data Analyst (all genders)', 'data analyst'],
            'gender neutral' => ['Data Analyst (gender neutral)', 'data analyst'],
            'leading marker' => ['(m/f/d) Java Developer', 'java developer'],
            'trailing marker after a dash' => ['Programista PHP – m/f/d', 'programista php'],
            'trailing separator after the marker is removed' => ['Senior Developer | (m/w/d)', 'senior developer'],
            'uppercase marker' => ['Tester Oprogramowania [K/M]', 'tester oprogramowania'],
            'title without noise is only normalized' => ['Product Manager', 'product manager'],
            'slash in a title is kept as a word break' => ['Developer C/C++', 'developer c c++'],
            'diacritics are folded' => ['Młodszy Programista (K/M)', 'mlodszy programista'],
            'NBSP before the marker' => ["Tester\u{00A0}(m/f/d)", 'tester'],
        ];
    }

    #[DataProvider('titles')]
    public function test_normalized_title(string $input, string $expected): void
    {
        $this->assertSame($expected, (new TextNormalizer)->forTitle($input));
    }

    public function test_it_is_deterministic(): void
    {
        $normalizer = new TextNormalizer;

        $this->assertSame($normalizer->forMatching('Łódź, Zdalnie'), $normalizer->forMatching('Łódź, Zdalnie'));
        $this->assertSame(['lodz', 'zdalnie'], $normalizer->tokens('Łódź, Zdalnie'));
    }

    public function test_display_text_is_not_modified_by_matching(): void
    {
        $original = 'Kraków';
        (new TextNormalizer)->forMatching($original);

        $this->assertSame('Kraków', $original);
    }
}
