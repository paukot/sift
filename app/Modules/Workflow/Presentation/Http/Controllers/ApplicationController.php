<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\Contracts\FollowUpSettings;
use App\Modules\Workflow\Application\DeleteExternalApplication;
use App\Modules\Workflow\Application\FindFetchedVacancies;
use App\Modules\Workflow\Application\FindLookalikeVacancy;
use App\Modules\Workflow\Application\ListApplications;
use App\Modules\Workflow\Application\ReadApplicationKit;
use App\Modules\Workflow\Application\RecordExternalApplication;
use App\Modules\Workflow\Application\TrackVacancyApplication;
use App\Modules\Workflow\Application\UpdateExternalApplication;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\ApplicationPresenter;
use App\Modules\Workflow\Presentation\Http\Requests\ApplicationPageRequest;
use App\Modules\Workflow\Presentation\Http\Requests\ApplicationStageRequest;
use App\Modules\Workflow\Presentation\Http\Requests\ExternalApplicationRequest;
use App\Modules\Workflow\Presentation\Http\Requests\FollowUpRequest;
use App\Modules\Workflow\Presentation\Http\Requests\TrackedVacancyRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Closure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's applications, from Sift and entered by hand.
 */
final class ApplicationController
{
    public function index(ApplicationPageRequest $request, ListApplications $list, FindLookalikeVacancy $lookalike, FindFetchedVacancies $find, FollowUpSettings $followUps, ReadApplicationKit $kit, ApplicationPresenter $presenter): Response
    {
        $query = $request->applicationQuery();

        return Inertia::render('Applications/Index', $presenter->index(
            $list($request->userId(), $query),
            $query,
            $lookalike($request->userId(), $request->company(), $request->title()),
            $find($request->userId(), $request->find()),
            $followUps->of($request->userId())->days,
            $kit->results($request->userId()),
        ));
    }

    public function store(ExternalApplicationRequest $request, RecordExternalApplication $record): RedirectResponse
    {
        return $this->changing(fn () => $record($request->userId(), $request->application()), 'Application added.');
    }

    public function track(TrackedVacancyRequest $request, TrackVacancyApplication $track): RedirectResponse
    {
        return $this->changing(fn () => $track($request->userId(), $request->vacancy()), 'Application added.');
    }

    public function update(ExternalApplicationRequest $request, UpdateExternalApplication $update, string $application): RedirectResponse
    {
        return $this->changing(fn () => $update($request->userId(), $application, $request->application()), 'Application saved.');
    }

    public function stage(ApplicationStageRequest $request, UpdateExternalApplication $update, string $application): RedirectResponse
    {
        return $this->changing(fn () => $update->stage($request->userId(), $application, $request->status()), 'Stage changed to '.$request->status().'.');
    }

    public function followUp(FollowUpRequest $request, UpdateExternalApplication $update, string $application): RedirectResponse
    {
        return $this->changing(fn () => $update->followUp($request->userId(), $application, $request->followUpOn(), $request->nextAction()), 'Follow-up saved.');
    }

    public function destroy(WorkflowRequest $request, DeleteExternalApplication $delete, string $application): RedirectResponse
    {
        return $this->changing(fn () => $delete($request->userId(), $application), 'Application deleted.');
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
