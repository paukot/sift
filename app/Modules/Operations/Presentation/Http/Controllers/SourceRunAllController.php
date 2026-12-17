<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\RequestAllActiveSourceRuns;
use App\Modules\Operations\Presentation\Http\Requests\StartAllSourceRunsRequest;
use Illuminate\Http\RedirectResponse;

final class SourceRunAllController
{
    public function __invoke(StartAllSourceRunsRequest $request, RequestAllActiveSourceRuns $requestAll): RedirectResponse
    {
        $result = $requestAll();
        $queued = count($result['queued']);
        $redirect = back();

        if ($queued > 0) {
            $redirect->with('success', 'Run requested for '.$queued.' '.($queued === 1 ? 'source' : 'sources').'. They appear in the run history once a worker picks them up.');
        }

        if ($result['refused'] !== []) {
            $redirect->with('error', implode(' ', $result['refused']));
        } elseif ($queued === 0) {
            $redirect->with('error', 'No source is enabled, so no run was queued.');
        }

        return $redirect;
    }
}
