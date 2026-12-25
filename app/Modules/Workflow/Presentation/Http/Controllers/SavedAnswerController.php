<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\ManageSavedAnswers;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\SavedAnswerRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Closure;
use Illuminate\Http\RedirectResponse;

/**
 * The signed-in user's saved answers.
 */
final class SavedAnswerController
{
    public function store(SavedAnswerRequest $request, ManageSavedAnswers $answers): RedirectResponse
    {
        return $this->changing(static fn () => $answers->add($request->userId(), $request->label(), $request->body()), 'Answer added.');
    }

    public function update(SavedAnswerRequest $request, ManageSavedAnswers $answers, string $answer): RedirectResponse
    {
        return $this->changing(static fn () => $answers->change($request->userId(), $answer, $request->label(), $request->body()), 'Answer saved.');
    }

    public function destroy(WorkflowRequest $request, ManageSavedAnswers $answers, string $answer): RedirectResponse
    {
        return $this->changing(static fn () => $answers->remove($request->userId(), $answer), 'Answer deleted.');
    }

    /**
     * @param  Closure(): mixed  $change
     */
    private function changing(Closure $change, string $done): RedirectResponse
    {
        try {
            $change();
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', $done);
    }
}
