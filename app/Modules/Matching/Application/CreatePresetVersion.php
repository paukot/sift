<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\NewPresetVersion;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * "Edits" a preset by adding its next version (docs/12, section 3): a stored
 * version never changes. Saving a configuration that is byte-identical, after
 * canonicalisation, to a version the preset already has returns that version
 * instead of creating a duplicate, so a repeated submit is harmless and a
 * revert to old content reuses the old version. The new version is not
 * activated.
 */
final readonly class CreatePresetVersion
{
    public function __construct(
        private PresetRepository $presets,
        private PresetConfigurationParser $parser,
        private PresetTermChecker $termChecker,
        private Clock $clock,
    ) {}

    /**
     * @param  array<array-key, mixed>  $document  the untyped preset configuration
     *
     * @throws InvalidPresetConfiguration
     * @throws PresetArchived
     */
    public function __invoke(string $presetId, string $editorUserId, array $document): PresetVersion
    {
        $configuration = $this->parser->parse($document);
        $this->termChecker->assertKnown($configuration);

        $hash = $configuration->hash();
        $now = $this->clock->now()->toDateTimeImmutable();
        $versionId = (string) Str::uuid7();

        return DB::transaction(function () use ($presetId, $editorUserId, $configuration, $hash, $now, $versionId): PresetVersion {
            $preset = $this->presets->lock($presetId) ?? throw new LogicException("Unknown preset {$presetId}.");

            if ($preset->isArchived()) {
                throw PresetArchived::cannotChange();
            }

            $existing = $this->presets->versionByHash($presetId, $hash);

            if ($existing !== null) {
                return $existing;
            }

            $latest = $this->presets->latestVersion($presetId);

            $this->presets->insertVersion(new NewPresetVersion(
                id: $versionId,
                presetId: $presetId,
                version: ($latest->version ?? 0) + 1,
                configuration: $configuration,
                matcherVersion: MatchingVersions::MATCHER,
                rankingVersion: MatchingVersions::RANKING,
                createdBy: $editorUserId,
                createdAt: $now,
            ));

            if ($preset->activeVersionId === null) {
                $this->presets->rename($presetId, $configuration->name, $now);
            }

            return $this->presets->findVersion($versionId) ?? throw new LogicException('The created preset version cannot be read back.');
        });
    }
}
