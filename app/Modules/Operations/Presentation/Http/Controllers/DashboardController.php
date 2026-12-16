<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\SourceHealthOverviewQuery;
use App\Modules\Operations\Presentation\Http\SourceHealthPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page: the compact source-health summary behind the Phase 1 exit gate.
 */
final class DashboardController
{
    public function __invoke(Request $request, SourceHealthOverviewQuery $overview, SourceHealthPresenter $presenter): Response
    {
        $summary = $overview((string) $request->user()?->getKey());

        return Inertia::render('Dashboard', [
            'counts' => $presenter->counts($summary->counts),
            'listingCounts' => $presenter->listingCounts($summary->listingCounts),
            'openQuarantineCount' => $summary->openQuarantineCount,
            'hidesBlocked' => $summary->hidesBlocked,
        ]);
    }
}
