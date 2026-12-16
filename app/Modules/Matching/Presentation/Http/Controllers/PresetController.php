<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\ArchivePreset;
use App\Modules\Matching\Application\BrowsePresets;
use App\Modules\Matching\Application\Contracts\PresetOwnerDirectory;
use App\Modules\Matching\Application\Data\PresetDetail;
use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetArchived;
use App\Modules\Matching\Application\PresetDocumentRejected;
use App\Modules\Matching\Application\PresetDocuments;
use App\Modules\Matching\Application\PresetFormOptions;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Presentation\Http\PresetFormErrors;
use App\Modules\Matching\Presentation\Http\PresetPresenter;
use App\Modules\Matching\Presentation\Http\Requests\PresetPageRequest;
use App\Modules\Matching\Presentation\Http\Requests\StorePresetRequest;
use App\Modules\Matching\Presentation\Http\Requests\UpdatePresetRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PresetController
{
    public function __construct(private readonly PresetPresenter $presenter) {}

    public function index(PresetPageRequest $request, BrowsePresets $browse): Response
    {
        return Inertia::render('Presets/Index', $this->presenter->index($browse($this->userId($request)), $request->showArchived()));
    }

    public function create(PresetPageRequest $request, PresetDocuments $documents, PresetFormOptions $options): Response
    {
        return Inertia::render('Presets/Editor', $this->presenter->createForm($documents->starter(), $options()));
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
            ->with('success', 'Preset created and active. Every listing is being evaluated in the background; the feed fills in as that finishes.');
    }

    public function update(UpdatePresetRequest $request, InspectPreset $inspect, PresetDocuments $documents, string $preset): RedirectResponse
    {
        $userId = $this->userId($request);
        $this->detail($inspect, $preset, $userId);

        try {
            $saved = $documents->update($preset, $userId, $request->document(), $request->description(), $request->priorityValue());
        } catch (PresetDocumentRejected $invalid) {
            throw PresetFormErrors::from($invalid);
        } catch (PresetArchived $archived) {
            return back()->with('error', $archived->getMessage());
        }

        return redirect()
            ->route('presets.show', $preset)
            ->with('success', $saved->activated
                ? "Saved. Version {$saved->version->version} is now active, and listings are being re-evaluated in the background."
                : "Saved. The configuration did not change, so version {$saved->version->version} stays active.");
    }

    public function destroy(PresetPageRequest $request, InspectPreset $inspect, ArchivePreset $archive, string $preset): RedirectResponse
    {
        $name = $this->detail($inspect, $preset, $this->userId($request))->preset->name;
        $archive($preset);

        return redirect()
            ->route('presets.index')
            ->with('success', "Archived \"{$name}\". It no longer matches anything; turn on \"Show archived\" to see its history.");
    }

    public function show(PresetPageRequest $request, InspectPreset $inspect, string $preset): Response
    {
        return Inertia::render('Presets/Show', $this->presenter->show($this->detail($inspect, $preset, $this->userId($request))));
    }

    private function detail(InspectPreset $inspect, string $presetId, string $userId): PresetDetail
    {
        try {
            return $inspect($presetId, $userId);
        } catch (PresetNotFound) {
            abort(404);
        }
    }

    private function userId(PresetPageRequest|StorePresetRequest $request): string
    {
        return (string) $request->user()?->getKey();
    }
}
