<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\MySearchQuery;
use App\Modules\Operations\Application\SourceHealthOverviewQuery;
use App\Modules\Operations\Presentation\Http\MySearchPresenter;
use App\Modules\Operations\Presentation\Http\SourceHealthPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page: the user's own search first, then the compact source-health
 * summary behind the Phase 1 exit gate.
 */
final class DashboardController
{
    public function __invoke(Request $request, SourceHealthOverviewQuery $overview, SourceHealthPresenter $presenter, MySearchQuery $mySearch, MySearchPresenter $mySearchPresenter): Response
    {
        $userId = (string) $request->user()?->getKey();
        $summary = $overview($userId);

        return Inertia::render('Dashboard', [
            'mySearch' => $mySearchPresenter->present($mySearch($userId)),
            'counts' => $presenter->counts($summary->counts),
            'listingCounts' => $presenter->listingCounts($summary->listingCounts),
            'openQuarantineCount' => $summary->openQuarantineCount,
            'hidesBlocked' => $summary->hidesBlocked,
        ]);
    }
}
