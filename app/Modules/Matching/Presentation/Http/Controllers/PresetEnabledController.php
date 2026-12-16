<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetArchived;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Application\SetPresetEnabled;
use App\Modules\Matching\Presentation\Http\Requests\SetPresetEnabledRequest;
use Illuminate\Http\RedirectResponse;

final class PresetEnabledController
{
    public function update(SetPresetEnabledRequest $request, InspectPreset $inspect, SetPresetEnabled $setEnabled, string $preset): RedirectResponse
    {
        try {
            $inspect($preset, (string) $request->user()?->getKey());
        } catch (PresetNotFound) {
            abort(404);
        }

        $enabled = $request->wantsEnabled();

        try {
            $setEnabled($preset, $enabled);
        } catch (PresetArchived $archived) {
            return back()->with('error', $archived->getMessage());
        }

        return back()->with('success', $enabled
            ? 'Preset enabled. Listings are being re-evaluated in the background.'
            : 'Preset disabled. It no longer matches anything, and its matches have left the feed.');
    }
}
