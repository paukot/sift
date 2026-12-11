<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\ChangeSourceEnabled;
use App\Modules\Operations\Application\SourceActionRefused;
use App\Modules\Operations\Application\SourceNotFound;
use App\Modules\Operations\Presentation\Http\Requests\UpdateSourceEnabledRequest;
use Illuminate\Http\RedirectResponse;

final class SourceEnabledController
{
    public function update(UpdateSourceEnabledRequest $request, ChangeSourceEnabled $changeEnabled, string $sourceCode): RedirectResponse
    {
        $enabled = $request->wantsEnabled();

        try {
            $changeEnabled($sourceCode, $enabled);
        } catch (SourceNotFound) {
            abort(404);
        } catch (SourceActionRefused $refusal) {
            return back()->withErrors(['enabled' => $refusal->getMessage()]);
        }

        return back()->with('success', $enabled
            ? 'Source enabled. The scheduler will poll it when it is due.'
            : 'Source disabled. Queued and future polls will not contact it.');
    }
}
