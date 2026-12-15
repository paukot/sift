<?php

namespace App\Modules\Matching\Application\Data;

/**
 * A preset with its whole version history.
 */
final readonly class PresetDetail
{
    /**
     * @param  list<PresetVersion>  $versions  newest first
     */
    public function __construct(
        public PresetSummary $preset,
        public array $versions,
        public int $matchCount,
    ) {}

    public function activeVersion(): ?PresetVersion
    {
        foreach ($this->versions as $version) {
            if ($version->id === $this->preset->activeVersionId) {
                return $version;
            }
        }

        return null;
    }

    public function version(string $versionId): ?PresetVersion
    {
        foreach ($this->versions as $version) {
            if ($version->id === $versionId) {
                return $version;
            }
        }

        return null;
    }
}
