<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\TextFolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextFolderTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function phrases(): array
    {
        return [
            'whole word' => ['Senior PHP Developer', 'PHP', true],
            'case insensitive' => ['senior php developer', 'PHP', true],
            'go is not inside Django' => ['Django Developer', 'go', false],
            'go as a word' => ['Backend Developer (Go)', 'go', true],
            'prefix is not a match' => ['PHPUnit Specialist', 'PHP', false],
            'multi word' => ['Remote Backend Developer wanted', 'Backend Developer', true],
            'word order matters' => ['Developer Backend', 'Backend Developer', false],
            'cplusplus' => ['Senior C++ Engineer', 'C++', true],
            'c is not c++' => ['Senior C++ Engineer', 'C#', false],
            'diacritics fold' => ['Programista Łódź', 'lodz', true],
            'polish letters' => ['Starszy Programista', 'PROGRAMISTA', true],
            'dotted name' => ['Node.js developer', 'node.js', true],
            'empty phrase never matches' => ['Anything', '   ', false],
        ];
    }

    #[DataProvider('phrases')]
    public function test_phrase_matching_respects_word_boundaries(string $text, string $phrase, bool $expected): void
    {
        $this->assertSame($expected, TextFolder::containsPhrase($text, $phrase));
    }

    public function test_names_compare_without_case_diacritics_or_spacing(): void
    {
        $this->assertTrue(TextFolder::sameName('  Żabka   Polska ', 'zabka polska'));
        $this->assertFalse(TextFolder::sameName('Acme', 'Acme Sp. z o.o.'));
    }
}
