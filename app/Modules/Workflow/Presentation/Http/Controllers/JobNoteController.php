<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\AddJobNote;
use App\Modules\Workflow\Application\RemoveJobNote;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\NoteRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Illuminate\Http\RedirectResponse;

final class JobNoteController
{
    public function store(NoteRequest $request, AddJobNote $add, string $cluster): RedirectResponse
    {
        try {
            $add($request->userId(), $cluster, $request->body());
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', 'Note added.');
    }

    public function destroy(WorkflowRequest $request, RemoveJobNote $remove, string $cluster, string $note): RedirectResponse
    {
        try {
            $remove($request->userId(), $note);
        } catch (WorkflowItemNotFound) {
            abort(404);
        }

        return back()->with('success', 'Note deleted.');
    }
}
