<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetDocumentRejected;
use App\Modules\Matching\Application\PresetDocuments;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Presentation\Http\Requests\PresetPageRequest;
use Illuminate\Http\RedirectResponse;

final class PresetDuplicateController
{
    public function store(PresetPageRequest $request, InspectPreset $inspect, PresetDocuments $documents, string $preset): RedirectResponse
    {
        $userId = (string) $request->user()?->getKey();

        try {
            $inspect($preset, $userId);
        } catch (PresetNotFound) {
            abort(404);
        }

        try {
            $copy = $documents->duplicate($preset, $userId);
        } catch (PresetDocumentRejected $invalid) {
            return back()->with('error', "This preset cannot be copied as it is. {$invalid->getMessage()}");
        }

        return redirect()
            ->route('presets.versions.create', $copy->presetId)
            ->with('success', 'Copy created and switched off. Change what you need, save, then switch it on.');
    }
}
