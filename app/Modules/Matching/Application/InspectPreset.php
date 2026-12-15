<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetDetail;

/**
 * One preset of a user with its version history. A preset that does not exist
 * and one that belongs to someone else look the same.
 */
final readonly class InspectPreset
{
    public function __construct(
        private PresetRepository $presets,
        private FeedReader $feed,
    ) {}

    /**
     * @throws PresetNotFound
     */
    public function __invoke(string $presetId, string $ownerUserId): PresetDetail
    {
        $preset = $this->presets->find($presetId);

        if ($preset === null || $preset->ownerUserId !== $ownerUserId) {
            throw new PresetNotFound("Preset {$presetId} was not found.");
        }

        return new PresetDetail(
            $preset,
            $this->presets->versionsOf($presetId),
            $this->feed->matchCountsByPreset($ownerUserId)[$presetId] ?? 0,
        );
    }
}
