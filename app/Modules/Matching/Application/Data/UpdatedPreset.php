<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The outcome of saving a preset: the version now in force, and whether saving
 * changed which one that is.
 */
final readonly class UpdatedPreset
{
    public function __construct(
        public PresetVersion $version,
        public bool $activated,
    ) {}
}
