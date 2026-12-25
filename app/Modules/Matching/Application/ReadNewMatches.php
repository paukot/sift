<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Contracts\FeedVisits;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\NewMatches;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;

/**
 * The vacancies new since the user's last look at the feed, counted with the
 * same filters as the feed's "only new" view. Asking does not count as a visit.
 */
final readonly class ReadNewMatches
{
    public const BEST = 5;

    public function __construct(
        private FeedReader $feed,
        private FeedVisits $visits,
        private BlockedEmployers $blocked,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId): NewMatches
    {
        $visit = $this->visits->find($userId);
        $since = $visit->openedAt($this->clock->now()->toDateTimeImmutable())->previousVisitedAt;

        if ($since === null) {
            return new NewMatches($visit->lastVisitedAt !== null, 0, []);
        }

        $criteria = (new FeedCriteria(onlyNew: true, grouped: true))
            ->since($since)
            ->withoutWorkflowStatuses(JobStatus::hiddenByDefault())
            ->excludingEmployers(array_keys($this->blocked->blockIdsByEmployerId($userId)));

        return new NewMatches(true, $this->feed->count($userId, $criteria), $this->feed->after($userId, $criteria, null, self::BEST));
    }
}
