<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\InspectPreset;
use App\Modules\Matching\Application\PresetDocumentRejected;
use App\Modules\Matching\Application\PresetDocuments;
use App\Modules\Matching\Application\PresetNotFound;
use App\Modules\Matching\Application\PreviewPreset;
use App\Modules\Matching\Presentation\Http\PresetFormErrors;
use App\Modules\Matching\Presentation\Http\PresetPresenter;
use App\Modules\Matching\Presentation\Http\Requests\PresetPageRequest;
use App\Modules\Matching\Presentation\Http\Requests\PreviewConfigurationRequest;
use Illuminate\Http\JsonResponse;

/**
 * Previews answer with JSON for the page to show beside the form. They are
 * POST requests because they run an evaluation over every stored listing, but
 * they change nothing.
 */
final class PresetPreviewController
{
    public function __construct(private readonly PresetPresenter $presenter) {}

    public function draft(PreviewConfigurationRequest $request, PresetDocuments $documents): JsonResponse
    {
        try {
            $result = $documents->preview($request->document());
        } catch (PresetDocumentRejected $invalid) {
            throw PresetFormErrors::from($invalid);
        }

        return response()->json($this->presenter->preview($result));
    }

    public function version(PresetPageRequest $request, InspectPreset $inspect, PreviewPreset $preview, string $preset, string $version): JsonResponse
    {
        try {
            $detail = $inspect($preset, (string) $request->user()?->getKey());
        } catch (PresetNotFound) {
            abort(404);
        }

        $stored = $detail->version($version) ?? abort(404);

        return response()->json($this->presenter->preview($preview->forVersion($stored->id)));
    }
}
