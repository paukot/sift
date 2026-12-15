<?php

namespace App\Modules\Matching\Domain;

/**
 * Dispatched after commit when a preset version becomes the active one, either
 * for the first time or by rollback to an older version. Consumers recalculate
 * evaluations for the new version; nothing in history is rewritten.
 */
final readonly class PresetVersionActivated
{
    public function __construct(
        public string $presetId,
        public string $versionId,
        public int $version,
        public string $configurationHash,
        public ?string $previousVersionId,
    ) {}
}
