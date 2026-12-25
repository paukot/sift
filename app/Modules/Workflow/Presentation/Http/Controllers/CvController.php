<?php

namespace App\Modules\Workflow\Presentation\Http\Controllers;

use App\Modules\Workflow\Application\ManageCvs;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Presentation\Http\Requests\CvRequest;
use App\Modules\Workflow\Presentation\Http\Requests\WorkflowRequest;
use Closure;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in user's CV versions.
 */
final class CvController
{
    public function store(CvRequest $request, ManageCvs $cvs): RedirectResponse
    {
        return $this->changing(static function () use ($request, $cvs): string {
            $cvs->add($request->userId(), $request->name(), $request->note(), $request->cvFile());

            return 'CV added.';
        });
    }

    public function update(CvRequest $request, ManageCvs $cvs, string $cv): RedirectResponse
    {
        return $this->changing(static function () use ($request, $cvs, $cv): string {
            $cvs->change($request->userId(), $cv, $request->name(), $request->note(), $request->cvFile());

            return 'CV saved.';
        });
    }

    public function destroy(WorkflowRequest $request, ManageCvs $cvs, string $cv): RedirectResponse
    {
        return $this->changing(static fn (): string => $cvs->remove($request->userId(), $cv)
            ? 'CV deleted.'
            : 'You applied with this CV, so it is kept there and no longer offered for new applications.');
    }

    public function offer(WorkflowRequest $request, ManageCvs $cvs, string $cv): RedirectResponse
    {
        return $this->changing(static function () use ($request, $cvs, $cv): string {
            $cvs->offerAgain($request->userId(), $cv);

            return 'This CV is offered for new applications again.';
        });
    }

    /**
     * Always a download, never shown inside the site: the file is whatever was uploaded.
     */
    public function file(WorkflowRequest $request, ManageCvs $cvs, string $cv): StreamedResponse
    {
        try {
            $file = $cvs->file($request->userId(), $cv);
        } catch (WorkflowItemNotFound) {
            abort(404);
        }

        return response()->streamDownload(static function () use ($file): void {
            echo $file->content;
        }, $file->name, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($file->content),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  Closure(): string  $change  makes the change and says what was done
     */
    private function changing(Closure $change): RedirectResponse
    {
        try {
            $done = $change();
        } catch (WorkflowItemNotFound) {
            abort(404);
        } catch (WorkflowRejected $rejected) {
            return back()->with('error', $rejected->getMessage());
        }

        return back()->with('success', $done);
    }
}
