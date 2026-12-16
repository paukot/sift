<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\PresetTermOptions;
use App\Modules\Matching\Presentation\Http\Requests\PresetPageRequest;
use Illuminate\Http\JsonResponse;

/**
 * The taxonomy terms of one type, which the preset form searches as the owner
 * types.
 */
final class PresetTermController
{
    public function __invoke(PresetPageRequest $request, PresetTermOptions $terms, string $type): JsonResponse
    {
        abort_unless(in_array($type, PresetTermOptions::TYPES, true), 404);

        return response()->json(['terms' => $terms($type)]);
    }
}
