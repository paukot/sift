<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\FeedCursor;
use App\Modules\Matching\Domain\InvalidFeedCursor;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeedCursorTest extends TestCase
{
    public function test_a_cursor_round_trips(): void
    {
        $cursor = new FeedCursor(87, new DateTimeImmutable('2026-12-10 08:00:00+00:00'), new DateTimeImmutable('2026-12-11 12:00:00+00:00'), '01a27b95-dd7b-7102-8875-0b4a5a2108b4');

        $decoded = FeedCursor::decode($cursor->encode());

        $this->assertSame(87, $decoded->score);
        $this->assertSame($cursor->publishedAt?->getTimestamp(), $decoded->publishedAt?->getTimestamp());
        $this->assertSame($cursor->firstSeenAt->getTimestamp(), $decoded->firstSeenAt->getTimestamp());
        $this->assertSame($cursor->clusterId, $decoded->clusterId);
    }

    public function test_an_unpublished_item_round_trips_with_no_publication_time(): void
    {
        $cursor = new FeedCursor(0, null, new DateTimeImmutable('2026-12-11 12:00:00+00:00'), 'cluster');

        $this->assertNull(FeedCursor::decode($cursor->encode())->publishedAt);
    }

    public function test_the_encoding_is_url_safe(): void
    {
        $cursor = new FeedCursor(100, new DateTimeImmutable('2026-12-10 08:00:00+00:00'), new DateTimeImmutable('2026-12-11 12:00:00+00:00'), str_repeat('~?>', 20));

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $cursor->encode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'not base64' => ['***'];
        yield 'not json' => [rtrim(strtr(base64_encode('hello'), '+/', '-_'), '=')];
        yield 'not an object' => [rtrim(strtr(base64_encode('"x"'), '+/', '-_'), '=')];
        yield 'missing key' => [rtrim(strtr(base64_encode('{"s":1,"p":null,"c":"x"}'), '+/', '-_'), '=')];
        yield 'score out of range' => [rtrim(strtr(base64_encode('{"s":101,"p":null,"f":1,"c":"x"}'), '+/', '-_'), '=')];
        yield 'text score' => [rtrim(strtr(base64_encode('{"s":"9","p":null,"f":1,"c":"x"}'), '+/', '-_'), '=')];
        yield 'empty cluster' => [rtrim(strtr(base64_encode('{"s":1,"p":null,"f":1,"c":""}'), '+/', '-_'), '=')];
        yield 'text time' => [rtrim(strtr(base64_encode('{"s":1,"p":"x","f":1,"c":"x"}'), '+/', '-_'), '=')];
    }

    #[DataProvider('malformed')]
    public function test_a_malformed_cursor_is_refused(string $cursor): void
    {
        $this->expectException(InvalidFeedCursor::class);

        FeedCursor::decode($cursor);
    }
}
