<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\BrowseFeed;
use App\Modules\Matching\Application\ClusterNotFound;
use App\Modules\Matching\Application\FeedCursorRejected;
use App\Modules\Matching\Application\InspectCluster;
use App\Modules\Matching\Application\RecordFeedVisit;
use App\Modules\Matching\Presentation\Http\ClusterPresenter;
use App\Modules\Matching\Presentation\Http\FeedPresenter;
use App\Modules\Matching\Presentation\Http\Requests\FeedIndexRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class FeedController
{
    public function __construct(
        private readonly FeedPresenter $presenter,
        private readonly ClusterPresenter $vacancies,
        private readonly InspectCluster $inspect,
    ) {}

    public function index(FeedIndexRequest $request, BrowseFeed $browse, RecordFeedVisit $recordVisit): Response|RedirectResponse
    {
        $criteria = $request->criteria();
        $filters = $request->safe()->except(['cursor', 'open']);

        $userId = (string) $request->user()?->getKey();

        if ($request->wantsOnlyReading()) {
            return Inertia::render('Feed/Index', ['reading' => $this->reading($request, $userId)]);
        }

        $seenUntil = $recordVisit($userId);
        $criteria = $criteria->since($seenUntil);

        try {
            $view = $browse($userId, $criteria, $request->cursor(), $request->pageSize());
        } catch (FeedCursorRejected) {
            return redirect()
                ->route('feed.index', $filters)
                ->with('error', 'That page link is not valid any more, so the feed starts again from the top.');
        }

        return Inertia::render('Feed/Index', [
            ...$this->presenter->index($view, $criteria, $filters, $request->cursor() !== null, $seenUntil, $request->pageSize(), $request->cursor()),
            'reading' => $this->reading($request, $userId),
        ]);
    }

    /**
     * The vacancy open in the reading pane, or null when none is or it no
     * longer exists. Its links lead back to this page of the feed with it open.
     *
     * @return array<string, mixed>|null
     */
    private function reading(FeedIndexRequest $request, string $userId): ?array
    {
        $open = $request->openVacancy();

        if ($open === null) {
            return null;
        }

        try {
            return $this->vacancies->reading(($this->inspect)($open, $userId), $request->validated());
        } catch (ClusterNotFound) {
            return null;
        }
    }
}
