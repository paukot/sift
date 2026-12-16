<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Domain\PresetSettingsChanged;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Switches a preset on or off. A disabled preset keeps its versions but is not
 * evaluated and has no rows in the feed.
 */
final readonly class SetPresetEnabled
{
    public function __construct(
        private PresetRepository $presets,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    /**
     * @throws PresetArchived
     */
    public function __invoke(string $presetId, bool $enabled): void
    {
        $event = DB::transaction(function () use ($presetId, $enabled): ?PresetSettingsChanged {
            $preset = $this->presets->lock($presetId) ?? throw new LogicException("Unknown preset {$presetId}.");

            if ($preset->isArchived()) {
                throw PresetArchived::cannotChange();
            }

            if ($preset->enabled === $enabled) {
                return null;
            }

            $this->presets->setEnabled($presetId, $enabled, $this->clock->now()->toDateTimeImmutable());

            return new PresetSettingsChanged($presetId, $enabled ? $preset->activeVersionId : null);
        });

        if ($event !== null) {
            DB::afterCommit(fn () => $this->events->dispatch($event));
        }
    }
}
