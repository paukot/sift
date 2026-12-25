<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\AddKnownSkill;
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
use App\Modules\Matching\Presentation\Http\Requests\StorePresetVersionRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The edit form, which starts from a stored version, and saving that form as a
 * version that is not activated. Saving from the form itself goes through
 * PresetController::update.
 */
final class PresetVersionController
{
    public function __construct(private readonly PresetPresenter $presenter) {}

    public function create(PresetPageRequest $request, InspectPreset $inspect, PresetFormOptions $options, AddKnownSkill $addSkill, string $preset): Response|RedirectResponse
    {
        $detail = $this->detail($inspect, $preset, (string) $request->user()?->getKey());

        if ($detail->preset->isArchived()) {
            return redirect()->route('presets.show', $preset)->with('error', PresetArchived::cannotChange()->getMessage());
        }

        $base = ($request->fromVersionId() !== null ? $detail->version($request->fromVersionId()) : null)
            ?? $detail->activeVersion()
            ?? $detail->versions[0]
            ?? abort(404);

        $skill = $request->skillToAdd();
        $added = $skill === null ? null : $addSkill($base->configuration, $skill);

        return Inertia::render('Presets/Editor', $this->presenter->versionForm($detail, $base, $options(), $added));
    }

    public function store(StorePresetVersionRequest $request, InspectPreset $inspect, PresetDocuments $documents, string $preset): RedirectResponse
    {
        $userId = (string) $request->user()?->getKey();
        $this->detail($inspect, $preset, $userId);

        try {
            $saved = $documents->addVersion($preset, $userId, $request->document());
        } catch (PresetDocumentRejected $invalid) {
            throw PresetFormErrors::from($invalid);
        } catch (PresetArchived $archived) {
            return back()->with('error', $archived->getMessage());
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
