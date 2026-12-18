<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\BrowseFeed;
use App\Modules\Matching\Application\FeedCursorRejected;
use App\Modules\Matching\Application\RecordFeedVisit;
use App\Modules\Matching\Presentation\Http\FeedPresenter;
use App\Modules\Matching\Presentation\Http\Requests\FeedIndexRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class FeedController
{
    public function __construct(private readonly FeedPresenter $presenter) {}

    public function index(FeedIndexRequest $request, BrowseFeed $browse, RecordFeedVisit $recordVisit): Response|RedirectResponse
    {
        $criteria = $request->criteria();
        $filters = $request->safe()->except('cursor');

        $userId = (string) $request->user()?->getKey();

        $seenUntil = $recordVisit($userId);
        $criteria = $criteria->since($seenUntil);

        try {
            $view = $browse($userId, $criteria, $request->cursor(), $request->pageSize());
        } catch (FeedCursorRejected) {
            return redirect()
                ->route('feed.index', $filters)
                ->with('error', 'That page link is not valid any more, so the feed starts again from the top.');
        }

        return Inertia::render('Feed/Index', $this->presenter->index($view, $criteria, $filters, $request->cursor() !== null, $seenUntil, $request->pageSize(), $request->cursor()));
    }
}
