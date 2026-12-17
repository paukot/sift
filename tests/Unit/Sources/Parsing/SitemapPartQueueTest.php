<?php

namespace Tests\Unit\Sources\Parsing;

use App\Modules\Sources\Infrastructure\Parsing\SitemapPartQueue;
use PHPUnit\Framework\TestCase;

class SitemapPartQueueTest extends TestCase
{
    public function test_a_queue_survives_encoding(): void
    {
        $parts = ['https://example.test/part0.xml', 'https://example.test/part1.xml'];

        $this->assertSame($parts, SitemapPartQueue::decode(SitemapPartQueue::encode($parts)));
    }

    public function test_decoding_drops_blank_lines_and_surrounding_whitespace(): void
    {
        $this->assertSame(
            ['https://example.test/part0.xml', 'https://example.test/part1.xml'],
            SitemapPartQueue::decode("  https://example.test/part0.xml \n\n https://example.test/part1.xml\n"),
        );
    }
}
