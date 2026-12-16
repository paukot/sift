<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\UpdatedPreset;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\PresetSettingsChanged;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Saves a preset as the owner edits it: the configuration becomes a new version
 * that is activated at once, in one transaction. A configuration identical to
 * the active version adds and activates nothing; one identical to an older
 * version activates that version again.
 */
final readonly class UpdatePreset
{
    public function __construct(
        private PresetRepository $presets,
        private CreatePresetVersion $createVersion,
        private ActivatePresetVersion $activate,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    /**
     * @param  array<array-key, mixed>  $document  the untyped preset configuration
     *
     * @throws InvalidPresetConfiguration
     * @throws PresetArchived
     */
    public function __invoke(string $presetId, string $editorUserId, array $document, ?string $description, int $priority): UpdatedPreset
    {
        return DB::transaction(function () use ($presetId, $editorUserId, $document, $description, $priority): UpdatedPreset {
            $preset = $this->presets->lock($presetId) ?? throw new LogicException("Unknown preset {$presetId}.");

            if ($preset->isArchived()) {
                throw PresetArchived::cannotChange();
            }

            $version = ($this->createVersion)($presetId, $editorUserId, $document);
            $activated = $preset->activeVersionId !== $version->id;

            if ($activated) {
                $version = ($this->activate)($presetId, $version->id);
            }

            if ($preset->description !== $description || $preset->priority !== $priority) {
                $this->presets->updateDetails($presetId, $description, $priority, $this->clock->now()->toDateTimeImmutable());
            }

            if ($preset->priority !== $priority) {
                DB::afterCommit(fn () => $this->events->dispatch(new PresetSettingsChanged($presetId)));
            }

            return new UpdatedPreset($version, $activated);
        });
    }
}
