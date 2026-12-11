<?php

namespace Tests\Unit\Operations;

use App\Modules\Operations\Domain\PolicyReviewState;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PolicyReviewStateTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, PolicyReviewState}>
     */
    public static function reviewDates(): iterable
    {
        yield 'no review date fails closed' => [null, PolicyReviewState::Expired];
        yield 'a review date in the past' => ['2026-12-10 00:00:00', PolicyReviewState::Expired];
        yield 'a review due this very second' => ['2026-12-11 12:00:00', PolicyReviewState::Expired];
        yield 'a review due within the warning window' => ['2026-12-25 12:00:00', PolicyReviewState::DueSoon];
        yield 'a review due just after the warning window' => ['2026-12-25 12:00:01', PolicyReviewState::Current];
        yield 'a review months away' => ['2027-03-11 00:00:00', PolicyReviewState::Current];
    }

    #[DataProvider('reviewDates')]
    public function test_review_state_depends_on_the_next_review_date(?string $nextReviewAt, PolicyReviewState $expected): void
    {
        $state = PolicyReviewState::at(
            $nextReviewAt === null ? null : new DateTimeImmutable($nextReviewAt),
            new DateTimeImmutable('2026-12-11 12:00:00'),
        );

        $this->assertSame($expected, $state);
    }
}
