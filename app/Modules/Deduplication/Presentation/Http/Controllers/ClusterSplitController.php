<?php

namespace App\Modules\Deduplication\Presentation\Http\Controllers;

use App\Modules\Deduplication\Application\ClusterNotFound;
use App\Modules\Deduplication\Application\DeduplicationRejected;
use App\Modules\Deduplication\Application\SplitListing;
use App\Modules\Deduplication\Presentation\Http\Requests\SplitListingRequest;
use Illuminate\Http\RedirectResponse;

final class ClusterSplitController
{
    public function store(SplitListingRequest $request, SplitListing $split, string $cluster): RedirectResponse
    {
        try {
            $outcome = $split($request->listingId(), $request->userId(), $request->reason(), $cluster);
        } catch (ClusterNotFound) {
            abort(404);
        } catch (DeduplicationRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return redirect()
            ->route('clusters.show', $outcome->originalClusterId)
            ->with('success', $outcome->split ? 'Listing split into its own vacancy and marked different from the remaining listings.' : 'That listing was already split out.');
    }
}
