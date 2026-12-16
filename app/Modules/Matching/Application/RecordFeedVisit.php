<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedVisits;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Notes that the user opened the feed, and says since when a vacancy is new to
 * them: the start of the visit before this one, or null on the first.
 */
final readonly class RecordFeedVisit
{
    public function __construct(
        private FeedVisits $visits,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId): ?DateTimeImmutable
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        return DB::transaction(function () use ($userId, $now): ?DateTimeImmutable {
            $stored = $this->visits->lock($userId);
            $visit = $stored->openedAt($now);

            if ($visit !== $stored) {
                $this->visits->save($userId, $visit);
            }

            return $visit->previousVisitedAt;
        });
    }
}
