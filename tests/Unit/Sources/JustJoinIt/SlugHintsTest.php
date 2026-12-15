<?php

namespace Tests\Unit\Sources\JustJoinIt;

use App\Modules\Sources\Infrastructure\Adapters\JustJoinIt\SlugHints;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SlugHintsTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function slugs(): array
    {
        return [
            'plain php category' => ['rublon-mlodszy-programista-php-k-m--zielona-gora-php', 'php'],
            'hash-suffixed php offer' => ['silky-coders-lead-developer-php-expert--gdansk-php-fb5c7c48', 'php'],
            'double-dash before city and category' => ['accenture-react-native-developer--warszawa-javascript', 'javascript'],
            'hash-suffixed testing offer' => ['billennium-senior-test-automation-engineer-warszawa-testing-38beb5a5', 'testing'],
            'uppercase hash and mixed case' => ['NORTHWIND-PHP-DEV-Krakow-PHP-ABCDEF12', 'php'],
            'trailing city without category' => ['epsilon-platform-engineer-poznan', 'poznan'],
            'only 8-hex hash returns null' => ['a1b2c3d4', null],
            'empty string returns null' => ['', null],
            'hyphens only returns null' => ['---', null],
            'trailing hyphen is ignored' => ['company-role-warszawa-javascript-', 'javascript'],
            'hash after multi-token city' => ['lsi-key-account-manager--zielona-gora-other-00ff1234', 'other'],
        ];
    }

    #[DataProvider('slugs')]
    public function test_it_extracts_category_hints_from_just_join_it_slugs(string $slug, ?string $expectedCategory): void
    {
        $hints = SlugHints::extract($slug, '2026-12-10T10:05:02+00:00');

        $this->assertSame($expectedCategory, $hints['category']);
        $this->assertSame('2026-12-10T10:05:02+00:00', $hints['lastmod']);
    }
}
