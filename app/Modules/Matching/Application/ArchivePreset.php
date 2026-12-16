<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Domain\PresetSettingsChanged;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Removes a preset from matching and the feed without deleting it. Archiving an
 * archived preset does nothing.
 */
final readonly class ArchivePreset
{
    public function __construct(
        private PresetRepository $presets,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    public function __invoke(string $presetId): void
    {
        $archived = DB::transaction(function () use ($presetId): bool {
            $preset = $this->presets->lock($presetId) ?? throw new LogicException("Unknown preset {$presetId}.");

            if ($preset->isArchived()) {
                return false;
            }

            $this->presets->archive($presetId, $this->clock->now()->toDateTimeImmutable());

            return true;
        });

        if ($archived) {
            DB::afterCommit(fn () => $this->events->dispatch(new PresetSettingsChanged($presetId)));
        }
    }
}
