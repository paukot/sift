<?php

namespace App\Modules\Matching\Domain;

/**
 * Dispatched after commit when something about a preset other than its active
 * version changes what the feed should show: it was enabled, disabled or
 * archived, or its priority moved.
 */
final readonly class PresetSettingsChanged
{
    /**
     * @param  string|null  $versionToEvaluate  set when the preset came back into
     *                                          matching and missed evaluations while it was away
     */
    public function __construct(
        public string $presetId,
        public ?string $versionToEvaluate = null,
    ) {}
}
