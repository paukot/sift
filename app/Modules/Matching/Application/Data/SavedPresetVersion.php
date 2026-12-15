<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The outcome of saving a configuration as a version: a configuration identical
 * to an existing version is not saved twice, and says so.
 */
final readonly class SavedPresetVersion
{
    public function __construct(
        public PresetVersion $version,
        public bool $created,
    ) {}
}
