<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\NewPreset;
use App\Modules\Matching\Application\Data\NewPresetVersion;
use App\Modules\Matching\Application\Data\PresetSummary;
use App\Modules\Matching\Application\Data\PresetVersion;
use DateTimeImmutable;

/**
 * Persistence of presets and their immutable versions. There is deliberately
 * no method that changes a version's content: a new configuration is a new
 * version, and the database refuses the update as well.
 */
interface PresetRepository
{
    public function insertPreset(NewPreset $preset): void;

    public function insertVersion(NewPresetVersion $version): void;

    public function find(string $presetId): ?PresetSummary;

    /**
     * The preset a tenant installed from the shipped template, if any.
     */
    /**
     * Every preset a user owns, enabled or not, by priority (lowest number
     * first), then name.
     *
     * @return list<PresetSummary>
     */
    public function forOwner(string $ownerUserId): array;

    public function findByTemplate(string $tenantId, string $templateCode): ?PresetSummary;

    /**
     * Reads the preset and takes a row lock until the surrounding transaction
     * ends, serialising version numbering and activation per preset.
     */
    public function lock(string $presetId): ?PresetSummary;

    public function findVersion(string $versionId): ?PresetVersion;

    /**
     * The active version of every enabled preset that has one, ordered by
     * preset id so a run is reproducible.
     *
     * @return list<PresetVersion>
     */
    public function activeVersions(): array;

    public function latestVersion(string $presetId): ?PresetVersion;

    public function versionByHash(string $presetId, string $configurationHash): ?PresetVersion;

    /**
     * @return list<PresetVersion> newest first
     */
    public function versionsOf(string $presetId): array;

    /**
     * Makes the version the preset's active one and sets the version's first
     * activation time when it has none. The preset's label follows the name in
     * the activated configuration.
     */
    public function markActive(string $presetId, string $versionId, string $name, DateTimeImmutable $at): void;

    /**
     * Updates the label of a preset that has no active version yet, so a draft
     * keeps showing the name of its newest version.
     */
    public function rename(string $presetId, string $name, DateTimeImmutable $at): void;
}
