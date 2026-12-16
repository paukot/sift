<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\ExportPreset;
use App\Modules\Matching\Application\PresetNotFound;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PresetExportController
{
    public function __invoke(Request $request, ExportPreset $export, string $preset): JsonResponse
    {
        try {
            $document = $export($preset, (string) $request->user()?->getKey());
        } catch (PresetNotFound) {
            abort(404);
        }

        return response()->json(
            $document,
            headers: ['Content-Disposition' => 'attachment; filename="sift-preset.json"'],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
