<?php

namespace App\Modules\Operations\Application;

use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Application\ReadNewMatches;
use App\Modules\Operations\Application\Data\MyFollowUp;
use App\Modules\Operations\Application\Data\MyMatch;
use App\Modules\Operations\Application\Data\MySearch;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\FollowUp;
use App\Modules\Workflow\Application\ReadSearchProgress;

/**
 * Query: the user's own search on the home page. Each module answers for its
 * own data; this only puts the answers side by side.
 */
final readonly class MySearchQuery
{
    public function __construct(
        private ReadSearchProgress $progress,
        private ReadNewMatches $newMatches,
    ) {}

    public function __invoke(string $userId): MySearch
    {
        $progress = ($this->progress)($userId);
        $matches = ($this->newMatches)($userId);

        return new MySearch(
            followUps: array_map(static fn (FollowUp $followUp): MyFollowUp => new MyFollowUp(
                $followUp->id, $followUp->kind === ApplicationRow::MANUAL,
                $followUp->title, $followUp->company, $followUp->dueOn, $followUp->isOverdue, $followUp->nextAction, $followUp->canBeRejected,
            ), $progress->followUps),
            inProgress: $progress->inProgress,
            hasVisitedFeed: $matches->hasVisited,
            newMatchCount: $matches->count,
            bestMatches: array_map(static fn (FeedItem $item): MyMatch => new MyMatch(
                $item->clusterId, $item->title, $item->employerName, $item->score,
            ), $matches->best),
        );
    }
}
