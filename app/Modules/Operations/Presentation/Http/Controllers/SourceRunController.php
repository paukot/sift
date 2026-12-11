<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\RequestManualSourceRun;
use App\Modules\Operations\Application\SourceActionRefused;
use App\Modules\Operations\Application\SourceNotFound;
use App\Modules\Operations\Presentation\Http\Requests\StartSourceRunRequest;
use Illuminate\Http\RedirectResponse;

final class SourceRunController
{
    public function store(StartSourceRunRequest $request, RequestManualSourceRun $requestRun, string $sourceCode): RedirectResponse
    {
        try {
            $requestRun($sourceCode);
        } catch (SourceNotFound) {
            abort(404);
        } catch (SourceActionRefused $refusal) {
            return back()->with('error', $refusal->getMessage());
        }

        return back()->with('success', 'Run requested. It appears in the run history once a worker picks it up.');
    }
}
