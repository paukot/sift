<?php

namespace App\Modules\Summaries\Presentation\Http\Controllers;

use App\Modules\Summaries\Application\RequestSummary;
use Illuminate\Http\RedirectResponse;

final class ListingSummaryController
{
    public function store(RequestSummary $requestSummary, string $listing): RedirectResponse
    {
        $blocker = $requestSummary($listing, retryFailed: true);

        return $blocker === null
            ? back()->with('success', 'Summary requested.')
            : back()->with('error', $blocker->message());
    }
}
