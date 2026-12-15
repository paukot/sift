<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\FeedRankKey;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class FeedRankKeyTest extends TestCase
{
    private function key(int $score, ?string $published, string $firstSeen, string $cluster): FeedRankKey
    {
        return new FeedRankKey(
            $score,
            $published === null ? null : new DateTimeImmutable($published),
            new DateTimeImmutable($firstSeen),
            $cluster,
        );
    }

    /**
     * @param  list<FeedRankKey>  $keys
     * @return list<string>
     */
    private function order(array $keys): array
    {
        usort($keys, FeedRankKey::compare(...));

        return array_map(static fn (FeedRankKey $key): string => $key->clusterId, $keys);
    }

    public function test_score_decides_first_then_publication_then_first_seen_then_cluster_id(): void
    {
        $keys = [
            $this->key(80, '2026-12-10 10:00:00', '2026-12-10 10:00:00', 'e'),
            $this->key(90, '2026-12-01 10:00:00', '2026-12-01 10:00:00', 'd'),
            $this->key(80, '2026-12-12 10:00:00', '2026-12-10 10:00:00', 'c'),
            $this->key(80, '2026-12-12 10:00:00', '2026-12-11 10:00:00', 'b'),
            $this->key(80, '2026-12-12 10:00:00', '2026-12-11 10:00:00', 'a'),
        ];

        $this->assertSame(['d', 'a', 'b', 'c', 'e'], $this->order($keys));
    }

    public function test_an_unpublished_listing_ranks_after_a_published_one_of_equal_score(): void
    {
        $keys = [
            $this->key(70, null, '2026-12-14 10:00:00', 'a'),
            $this->key(70, '2020-01-01 00:00:00', '2020-01-01 00:00:00', 'b'),
        ];

        $this->assertSame(['b', 'a'], $this->order($keys));
    }

    public function test_the_order_does_not_depend_on_the_input_order(): void
    {
        $keys = [
            $this->key(60, '2026-12-10 10:00:00', '2026-12-10 10:00:00', 'm'),
            $this->key(60, '2026-12-10 10:00:00', '2026-12-10 10:00:00', 'k'),
            $this->key(60, null, '2026-12-09 10:00:00', 'z'),
            $this->key(75, null, '2026-12-01 10:00:00', 'q'),
            $this->key(60, '2026-12-11 10:00:00', '2026-12-01 10:00:00', 'p'),
        ];
        $expected = $this->order($keys);

        for ($rotation = 1; $rotation < count($keys); $rotation++) {
            $this->assertSame($expected, $this->order(array_merge(array_slice($keys, $rotation), array_slice($keys, 0, $rotation))));
        }

        $this->assertSame($expected, $this->order(array_reverse($keys)));
    }

    public function test_two_different_keys_never_compare_as_equal(): void
    {
        $left = $this->key(60, null, '2026-12-09 10:00:00', 'a');
        $right = $this->key(60, null, '2026-12-09 10:00:00', 'b');

        $this->assertNotSame(0, FeedRankKey::compare($left, $right));
        $this->assertSame(0, FeedRankKey::compare($left, $left));
    }
}
