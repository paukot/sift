<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Data\PresetVersion;

/**
 * A preset's configuration as a document to download (docs/08, section 9): the
 * active version, or the newest when none is active. Only the account it belongs to gets it.
 */
final readonly class ExportPreset
{
    public function __construct(private InspectPreset $inspect) {}

    /**
     * @return array{name: string, description: string|null, version: int, configuration: mixed}
     *
     * @throws PresetNotFound
     */
    public function __invoke(string $presetId, string $ownerUserId): array
    {
        $detail = ($this->inspect)($presetId, $ownerUserId);
        /** @var PresetVersion|null $version */
        $version = $detail->activeVersion() ?? $detail->versions[0] ?? null;

        if ($version === null) {
            throw new PresetNotFound("Preset {$presetId} has no version.");
        }

        return [
            'name' => $detail->preset->name,
            'description' => $detail->preset->description,
            'version' => $version->version,
            'configuration' => json_decode($version->configuration->canonicalJson(), true, 32, JSON_THROW_ON_ERROR),
        ];
    }
}
