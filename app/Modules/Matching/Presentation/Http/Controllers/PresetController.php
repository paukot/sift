<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\BrowsePresets;
use App\Modules\Matching\Application\Contracts\PresetOwnerDirectory;
use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetDocumentRejected;
use App\Modules\Matching\Application\PresetDocuments;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Presentation\Http\PresetFormErrors;
use App\Modules\Matching\Presentation\Http\PresetPresenter;
use App\Modules\Matching\Presentation\Http\Requests\PresetPageRequest;
use App\Modules\Matching\Presentation\Http\Requests\StorePresetRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PresetController
{
    public function __construct(private readonly PresetPresenter $presenter) {}

    public function index(PresetPageRequest $request, BrowsePresets $browse): Response
    {
        return Inertia::render('Presets/Index', $this->presenter->index($browse($this->userId($request))));
    }

    public function create(PresetPageRequest $request, PresetDocuments $documents): Response
    {
        return Inertia::render('Presets/Editor', $this->presenter->createForm($documents->starter()));
    }

    public function store(StorePresetRequest $request, PresetDocuments $documents, PresetOwnerDirectory $owners): RedirectResponse
    {
        $owner = $owners->byUserId($this->userId($request)) ?? abort(403);

        try {
            $version = $documents->create($owner->tenantId, $owner->userId, $request->document(), $request->description(), $request->priorityValue());
        } catch (PresetDocumentRejected $invalid) {
            throw PresetFormErrors::from($invalid);
        }

        return redirect()
            ->route('presets.show', $version->presetId)
            ->with('success', 'Preset created. It is not active yet: preview its version below, then activate it.');
    }

    public function show(PresetPageRequest $request, InspectPreset $inspect, string $preset): Response
    {
        try {
            $detail = $inspect($preset, $this->userId($request));
        } catch (PresetNotFound) {
            abort(404);
        }

        return Inertia::render('Presets/Show', $this->presenter->show($detail));
    }

    private function userId(PresetPageRequest|StorePresetRequest $request): string
    {
        return (string) $request->user()?->getKey();
    }
}
