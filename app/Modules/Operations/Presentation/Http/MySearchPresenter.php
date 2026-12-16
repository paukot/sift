<?php

namespace App\Modules\Operations\Presentation\Http;

use App\Modules\Operations\Application\Data\MyFollowUp;
use App\Modules\Operations\Application\Data\MyMatch;
use App\Modules\Operations\Application\Data\MySearch;

/**
 * The "My search" section of the dashboard, with every link built from a route.
 */
final class MySearchPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(MySearch $search): array
    {
        $stages = [];

        foreach ($search->inProgress as $stage => $count) {
            $stages[] = [
                'stage' => $stage,
                'label' => ucfirst($stage),
                'count' => $count,
                'url' => route('applications.index', ['stage' => $stage], absolute: false),
            ];
        }

        return [
            'followUps' => array_map(static fn (MyFollowUp $followUp): array => [
                'title' => $followUp->title,
                'company' => $followUp->company,
                'dueOn' => $followUp->dueOn,
                'isOverdue' => $followUp->isOverdue,
                'nextAction' => $followUp->nextAction,
                'url' => $followUp->clusterId === null
                    ? route('applications.index', ['kind' => 'manual'], absolute: false)
                    : route('clusters.show', $followUp->clusterId, absolute: false),
            ], $search->followUps),
            'stages' => $stages,
            'newMatches' => [
                'hasVisited' => $search->hasVisitedFeed,
                'count' => $search->newMatchCount,
                'best' => array_map(static fn (MyMatch $match): array => [
                    'title' => $match->title,
                    'company' => $match->company,
                    'score' => $match->score,
                    'url' => route('clusters.show', $match->clusterId, absolute: false),
                ], $search->bestMatches),
                'url' => route('feed.index', ['new' => '1'], absolute: false),
            ],
        ];
    }
}
