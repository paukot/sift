<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Copies a preset, from its active version or else its newest one. The copy
 * starts switched off, so it can be changed before it matches anything; an
 * archived preset can be copied too.
 */
final readonly class DuplicatePreset
{
    private const SUFFIX = ' (copy)';

    private const MAX_NAME_LENGTH = 120;

    public function __construct(
        private PresetRepository $presets,
        private CreatePreset $createPreset,
        private ActivatePresetVersion $activate,
        private Clock $clock,
    ) {}

    /**
     * @return PresetVersion the first version of the copy
     *
     * @throws InvalidPresetConfiguration when the source refers to a term the taxonomy no longer has
     */
    public function __invoke(string $presetId, string $editorUserId): PresetVersion
    {
        return DB::transaction(function () use ($presetId, $editorUserId): PresetVersion {
            $source = $this->presets->find($presetId) ?? throw new LogicException("Unknown preset {$presetId}.");
            $version = ($source->activeVersionId === null
                ? $this->presets->latestVersion($presetId)
                : $this->presets->findVersion($source->activeVersionId))
                ?? throw new LogicException("Preset {$presetId} has no version to copy.");

            $document = $version->configuration->toCanonicalArray();
            $document['name'] = rtrim(mb_substr($version->configuration->name, 0, self::MAX_NAME_LENGTH - mb_strlen(self::SUFFIX))).self::SUFFIX;

            $copy = ($this->createPreset)($source->tenantId, $editorUserId, $document, $source->description, $source->priority);
            $this->presets->setEnabled($copy->presetId, false, $this->clock->now()->toDateTimeImmutable());

            return ($this->activate)($copy->presetId, $copy->id);
        });
    }
}
