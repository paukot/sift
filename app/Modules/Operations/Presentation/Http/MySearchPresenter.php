<?php

namespace App\Modules\Operations\Presentation\Http;

use App\Modules\Operations\Application\Data\MyFollowUp;
use App\Modules\Operations\Application\Data\MyMatch;
use App\Modules\Operations\Application\Data\MySearch;
use App\Shared\Clock\Clock;

/**
 * The "My search" section of the dashboard, with every link built from a route.
 */
final readonly class MySearchPresenter
{
    /** How far "later" moves a follow-up. */
    private const POSTPONE_DAYS = 7;

    public function __construct(private Clock $clock) {}

    /**
     * @return array<string, mixed>
     */
    public function present(MySearch $search): array
    {
        $stages = [];
        $later = $this->clock->now()->addDays(self::POSTPONE_DAYS)->format('Y-m-d');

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
                'id' => $followUp->id,
                'title' => $followUp->title,
                'company' => $followUp->company,
                'dueOn' => $followUp->dueOn,
                'isOverdue' => $followUp->isOverdue,
                'nextAction' => $followUp->nextAction,
                'laterOn' => $later,
                'canBeRejected' => $followUp->canBeRejected,
                'url' => $followUp->isManual
                    ? route('applications.index', ['kind' => 'manual'], absolute: false)
                    : route('clusters.show', $followUp->id, absolute: false),
                'urls' => [
                    'followUp' => route($followUp->isManual ? 'applications.follow-up' : 'workflow.follow-up', $followUp->id, absolute: false),
                    'status' => route($followUp->isManual ? 'applications.stage' : 'workflow.status', $followUp->id, absolute: false),
                ],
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
