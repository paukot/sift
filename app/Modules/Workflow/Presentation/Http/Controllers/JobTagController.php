<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\TagJob;
use App\Modules\Workflow\Application\UntagJob;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\TagRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Illuminate\Http\RedirectResponse;

final class JobTagController
{
    public function store(TagRequest $request, TagJob $tag, string $cluster): RedirectResponse
    {
        try {
            $added = $tag($request->userId(), $cluster, $request->tagName());
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', "Tagged {$added->name}.");
    }

    public function destroy(WorkflowRequest $request, UntagJob $untag, string $cluster, string $tag): RedirectResponse
    {
        try {
            $untag($request->userId(), $cluster, $tag);
        } catch (WorkflowItemNotFound) {
            abort(404);
        }

        return back()->with('success', 'Tag removed.');
    }
}
