<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\FeedVisit;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class FeedVisitTest extends TestCase
{
    public function test_the_first_visit_has_nothing_before_it(): void
    {
        $now = new DateTimeImmutable('2026-12-11 12:00:00');

        $visit = (new FeedVisit)->openedAt($now);

        $this->assertEquals($now, $visit->lastVisitedAt);
        $this->assertNull($visit->previousVisitedAt);
    }

    public function test_opening_the_feed_again_within_half_an_hour_is_the_same_visit(): void
    {
        $visit = new FeedVisit(new DateTimeImmutable('2026-12-11 12:00:00'), new DateTimeImmutable('2026-12-10 09:00:00'));

        $this->assertSame($visit, $visit->openedAt(new DateTimeImmutable('2026-12-11 12:30:00')));
    }

    public function test_a_later_visit_moves_the_line_to_the_start_of_the_last_one(): void
    {
        $last = new DateTimeImmutable('2026-12-11 12:00:00');
        $now = new DateTimeImmutable('2026-12-11 12:30:01');

        $visit = (new FeedVisit($last, new DateTimeImmutable('2026-12-10 09:00:00')))->openedAt($now);

        $this->assertEquals($now, $visit->lastVisitedAt);
        $this->assertEquals($last, $visit->previousVisitedAt);
    }
}
