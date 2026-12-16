<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetArchived;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Presentation\Http\Requests\ActivatePresetVersionRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Activating a version, and rolling back by activating an older one. The
 * recalculation starts from the activation event, not from here.
 */
final class PresetActivationController
{
    public function store(ActivatePresetVersionRequest $request, InspectPreset $inspect, ActivatePresetVersion $activate, string $preset, string $version): RedirectResponse
    {
        try {
            $detail = $inspect($preset, (string) $request->user()?->getKey());
        } catch (PresetNotFound) {
            abort(404);
        }

        $target = $detail->version($version) ?? abort(404);

        if ($detail->preset->activeVersionId === $target->id) {
            return back()->with('error', "Version {$target->version} is already the active version.");
        }

        try {
            $activate($preset, $target->id);
        } catch (PresetArchived $archived) {
            return back()->with('error', $archived->getMessage());
        }

        return back()->with('success', "Version {$target->version} is now active. Every listing is being re-evaluated in the background; the feed fills in as that finishes.");
    }
}
