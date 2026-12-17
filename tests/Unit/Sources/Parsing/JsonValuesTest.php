<?php

namespace Tests\Unit\Sources\Parsing;

use App\Modules\Sources\Infrastructure\Parsing\JsonValues;
use PHPUnit\Framework\TestCase;

class JsonValuesTest extends TestCase
{
    public function test_text_collapses_unicode_whitespace_and_rejects_blanks_and_non_strings(): void
    {
        $this->assertSame('Senior PHP Developer', JsonValues::text("  Senior\u{00A0}\u{202F}PHP \n Developer "));
        $this->assertNull(JsonValues::text(" \u{00A0} "));
        $this->assertNull(JsonValues::text(42));
        $this->assertNull(JsonValues::text(null));
    }

    public function test_string_list_cleans_items_and_drops_repeats_unless_asked_not_to(): void
    {
        $raw = [' PHP ', 'PHP', 7, '', 'Laravel'];

        $this->assertSame(['PHP', 'Laravel'], JsonValues::stringList($raw));
        $this->assertSame(['PHP', 'PHP', 'Laravel'], JsonValues::stringList($raw, distinct: false));
        $this->assertSame([], JsonValues::stringList('PHP'));
    }

    public function test_non_blank_strings_keeps_items_exactly_as_given(): void
    {
        $this->assertSame([' PHP ', 'Laravel'], JsonValues::nonBlankStrings([' PHP ', '  ', null, 'Laravel']));
        $this->assertSame([], JsonValues::nonBlankStrings('PHP'));
    }

    public function test_names_reads_one_key_with_fallbacks_and_drops_repeats(): void
    {
        $entries = [
            ['name' => 'Senior '],
            ['pracujPlName' => 'Mid'],
            ['name' => 'Senior'],
            'not an object',
            ['other' => 'Junior'],
        ];

        $this->assertSame(['Senior', 'Mid'], JsonValues::names($entries, 'name', 'pracujPlName'));
        $this->assertSame(['Senior'], JsonValues::names($entries));
    }
}
