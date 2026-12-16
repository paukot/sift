<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetOverview;

/**
 * The presets a user owns, archived ones included, each with its active version
 * and the number of open clusters it currently represents in the feed.
 */
final readonly class BrowsePresets
{
    public function __construct(
        private PresetRepository $presets,
        private FeedReader $feed,
    ) {}

    /**
     * @return list<PresetOverview>
     */
    public function __invoke(string $ownerUserId): array
    {
        $counts = $this->feed->matchCountsByPreset($ownerUserId);
        $presets = $this->presets->forOwner($ownerUserId, includeArchived: true);
        $versionsByPreset = $this->presets->versionsOfMany(array_column($presets, 'id'));
        $overviews = [];

        foreach ($presets as $preset) {
            $versions = $versionsByPreset[$preset->id] ?? [];
            $active = null;

            foreach ($versions as $version) {
                if ($version->id === $preset->activeVersionId) {
                    $active = $version;
                }
            }

            $overviews[] = new PresetOverview($preset, $active, count($versions), $counts[$preset->id] ?? 0);
        }

        return $overviews;
    }
}
