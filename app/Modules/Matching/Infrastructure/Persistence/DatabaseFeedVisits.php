<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedVisits;
use App\Modules\Matching\Domain\FeedVisit;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DatabaseFeedVisits implements FeedVisits
{
    public function find(string $userId): FeedVisit
    {
        return $this->visit($this->row($userId));
    }

    public function lock(string $userId): FeedVisit
    {
        return $this->visit($this->row($userId)->lockForUpdate());
    }

    public function save(string $userId, FeedVisit $visit): void
    {
        $this->row($userId)->update([
            'feed_last_visited_at' => $this->stored($visit->lastVisitedAt),
            'feed_previous_visited_at' => $this->stored($visit->previousVisitedAt),
        ]);
    }

    private function row(string $userId): Builder
    {
        return DB::table('users')->where('id', $userId);
    }

    private function visit(Builder $query): FeedVisit
    {
        $row = $query->first(['feed_last_visited_at', 'feed_previous_visited_at']);

        return new FeedVisit(
            $this->moment($row->feed_last_visited_at ?? null),
            $this->moment($row->feed_previous_visited_at ?? null),
        );
    }

    private function moment(mixed $stored): ?DateTimeImmutable
    {
        return is_string($stored) ? new DateTimeImmutable($stored) : null;
    }

    private function stored(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');
    }
}
