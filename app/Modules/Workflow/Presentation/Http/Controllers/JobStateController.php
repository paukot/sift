<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\RecordSentCv;
use App\Modules\Workflow\Application\RestoreJobState;
use App\Modules\Workflow\Application\ScheduleFollowUp;
use App\Modules\Workflow\Application\TransitionJobState;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\FollowUpRequest;
use App\Modules\Workflow\Presentation\Http\Requests\SentCvRequest;
use App\Modules\Workflow\Presentation\Http\Requests\TransitionJobStateRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Status changes and the follow-up of one vacancy, always for the signed-in
 * user. A refused change flashes the reason and changes nothing.
 */
final class JobStateController
{
    public function transition(TransitionJobStateRequest $request, TransitionJobState $transition, string $cluster): RedirectResponse
    {
        try {
            $outcome = $transition($request->userId(), $cluster, $request->status(), $request->reason(), $request->appliedOn(), $request->appliedListingId(), cvId: $request->cvId());
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        $followUp = $outcome->followUpSetOn === null ? '' : ' Follow-up set for '.$outcome->followUpSetOn->format('j M Y').'.';
        $response = back()->with('success', 'Status changed to '.$request->status().'.'.$followUp);

        // An application is recorded through a dialog; every other move is one click or key away, so it can be taken back.
        return $outcome->isUndoable ? $response->with('undo', [$cluster]) : $response;
    }

    public function restore(WorkflowRequest $request, RestoreJobState $restore, string $cluster): RedirectResponse
    {
        try {
            $restore($request->userId(), $cluster);
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', 'The vacancy is back.');
    }

    public function followUp(FollowUpRequest $request, ScheduleFollowUp $schedule, string $cluster): RedirectResponse
    {
        try {
            $schedule($request->userId(), $cluster, $request->followUpOn(), $request->nextAction());
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', 'Follow-up saved.');
    }

    public function cv(SentCvRequest $request, RecordSentCv $record, string $cluster): RedirectResponse
    {
        try {
            $record($request->userId(), $cluster, $request->cvId());
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', 'CV saved.');
    }
}
