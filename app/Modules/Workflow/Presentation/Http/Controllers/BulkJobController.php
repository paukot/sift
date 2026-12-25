<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\BulkTransitionJobs;
use App\Modules\Workflow\Application\UndoLastMoves;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\BulkJobRequest;
use App\Modules\Workflow\Presentation\Http\Requests\UndoMovesRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Mark many vacancies seen or dismiss them from the feed, and take a move back. All or nothing; the
 * ones that cannot make the move are reported, not forced.
 */
final class BulkJobController
{
    public function store(BulkJobRequest $request, BulkTransitionJobs $bulk): RedirectResponse
    {
        try {
            $outcome = $bulk($request->userId(), $request->clusterIds(), $request->action());
        } catch (WorkflowItemNotFound|WorkflowRejected $refused) {
            return back()->with('error', $refused->getMessage());
        }

        $verb = $request->action() === 'dismiss' ? 'Dismissed' : 'Marked as seen:';
        $message = "{$verb} {$outcome->changed()} vacancies.";

        if ($outcome->skipped() > 0) {
            $message .= " {$outcome->skipped()} could not make that move and were left as they are.";
        }

        $response = back()->with('success', $message);

        return $outcome->changed() === 0 ? $response : $response->with('undo', $outcome->changedClusterIds);
    }

    /**
     * Takes back the last move of the given vacancies.
     */
    public function undo(UndoMovesRequest $request, UndoLastMoves $undo): RedirectResponse
    {
        try {
            $undo($request->userId(), $request->clusterIds());
        } catch (WorkflowRejected $refused) {
            return back()->with('error', $refused->getMessage());
        }

        $count = count(array_unique($request->clusterIds()));

        return back()->with('success', $count === 1 ? 'The vacancy is back where it was.' : "{$count} vacancies are back where they were.");
    }
}
