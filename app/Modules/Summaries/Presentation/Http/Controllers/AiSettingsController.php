<?php

namespace App\Modules\Summaries\Presentation\Http\Controllers;

use App\Modules\Summaries\Application\GetAiOverview;
use App\Modules\Summaries\Application\SetAiEnabled;
use App\Modules\Summaries\Presentation\Http\AiSettingsPresenter;
use App\Modules\Summaries\Presentation\Http\Requests\UpdateAiSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AiSettingsController
{
    public function show(Request $request, GetAiOverview $overview, AiSettingsPresenter $presenter): Response
    {
        return Inertia::render('Summaries/Index', $presenter->show($overview((string) $request->user()?->getKey())));
    }

    public function update(UpdateAiSettingsRequest $request, SetAiEnabled $setEnabled): RedirectResponse
    {
        $enabled = $request->boolean('enabled');
        $setEnabled((string) $request->user()?->getKey(), $enabled);

        return redirect()->route('summaries.index')->with('success', $enabled ? 'AI summaries switched on.' : 'AI summaries switched off.');
    }
}
