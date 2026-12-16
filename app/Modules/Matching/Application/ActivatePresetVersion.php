<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\PresetVersionActivated;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Makes one version of a preset the active one. Activating an older version is
 * the rollback: nothing is mutated, the pointer moves. Activating the version
 * that is already active is a no-op and dispatches nothing, so a repeated click
 * cannot schedule a second recalculation.
 *
 * PresetVersionActivated is dispatched after the outermost commit.
 */
final readonly class ActivatePresetVersion
{
    public function __construct(
        private PresetRepository $presets,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    public function __invoke(string $presetId, string $versionId): PresetVersion
    {
        $activated = DB::transaction(function () use ($presetId, $versionId): array {
            $preset = $this->presets->lock($presetId) ?? throw new LogicException("Unknown preset {$presetId}.");

            if ($preset->isArchived()) {
                throw PresetArchived::cannotChange();
            }

            $version = $this->presets->findVersion($versionId);

            if ($version === null || $version->presetId !== $presetId) {
                throw new LogicException("Version {$versionId} does not belong to preset {$presetId}.");
            }

            if ($preset->activeVersionId === $versionId) {
                return [$version, null];
            }

            $this->presets->markActive($presetId, $versionId, $version->configuration->name, $this->clock->now()->toDateTimeImmutable());

            return [
                $this->presets->findVersion($versionId) ?? $version,
                new PresetVersionActivated($presetId, $versionId, $version->version, $version->configurationHash, $preset->activeVersionId),
            ];
        });

        [$version, $event] = $activated;

        if ($event !== null) {
            DB::afterCommit(fn () => $this->events->dispatch($event));
        }

        return $version;
    }
}
