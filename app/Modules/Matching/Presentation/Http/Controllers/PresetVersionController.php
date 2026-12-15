<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\Data\PresetDetail;
use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetDocumentRejected;
use App\Modules\Matching\Application\PresetDocuments;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Presentation\Http\PresetFormErrors;
use App\Modules\Matching\Presentation\Http\PresetPresenter;
use App\Modules\Matching\Presentation\Http\Requests\PresetPageRequest;
use App\Modules\Matching\Presentation\Http\Requests\StorePresetVersionRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Editing" a preset: the form starts from a stored version and saves the
 * result as the next version, never over the old one.
 */
final class PresetVersionController
{
    public function __construct(private readonly PresetPresenter $presenter) {}

    public function create(PresetPageRequest $request, InspectPreset $inspect, string $preset): Response
    {
        $detail = $this->detail($inspect, $preset, (string) $request->user()?->getKey());
        $base = ($request->fromVersionId() !== null ? $detail->version($request->fromVersionId()) : null)
            ?? $detail->activeVersion()
            ?? $detail->versions[0]
            ?? abort(404);

        return Inertia::render('Presets/Editor', $this->presenter->versionForm($detail, $base));
    }

    public function store(StorePresetVersionRequest $request, InspectPreset $inspect, PresetDocuments $documents, string $preset): RedirectResponse
    {
        $userId = (string) $request->user()?->getKey();
        $this->detail($inspect, $preset, $userId);

        try {
            $saved = $documents->addVersion($preset, $userId, $request->document());
        } catch (PresetDocumentRejected $invalid) {
            throw PresetFormErrors::from($invalid);
        }

        return redirect()
            ->route('presets.show', $preset)
            ->with('success', $saved->created
                ? "Saved as version {$saved->version->version}. It is not active yet."
                : "That configuration is already version {$saved->version->version}, so nothing new was saved.");
    }

    private function detail(InspectPreset $inspect, string $presetId, string $userId): PresetDetail
    {
        try {
            return $inspect($presetId, $userId);
        } catch (PresetNotFound) {
            abort(404);
        }
    }
}
