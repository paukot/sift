<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetPreview;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\Data\SavedPresetVersion;
use App\Modules\Matching\Application\Data\UpdatedPreset;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use Illuminate\Support\Facades\DB;

/**
 * The entry points for configurations that a person typed: create a preset,
 * save it, add a version, preview a draft. A refusal leaves as one application
 * exception whatever rule found it, so the screens never depend on how the
 * domain reports an invalid document.
 */
final readonly class PresetDocuments
{
    public function __construct(
        private CreatePreset $createPreset,
        private CreatePresetVersion $createVersion,
        private ActivatePresetVersion $activate,
        private UpdatePreset $updatePreset,
        private DuplicatePreset $duplicatePreset,
        private PreviewPreset $preview,
        private PresetRepository $presets,
        private PresetConfigurationParser $parser,
    ) {}

    /**
     * The canonical document of a minimal preset, as the starting text of a new one.
     *
     * @return array<string, mixed>
     */
    public function starter(): array
    {
        return $this->parser->parse([
            'schemaVersion' => 2,
            'name' => 'New preset',
            'roles' => ['backend'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow', 'officeFrequency' => 'allow'],
        ])->toCanonicalArray();
    }

    /**
     * Creates the preset with its first version and activates it, so saving the
     * form is all it takes.
     *
     * @param  array<array-key, mixed>  $document
     *
     * @throws PresetDocumentRejected
     */
    public function create(string $tenantId, string $ownerUserId, array $document, ?string $description, int $priority): PresetVersion
    {
        try {
            return DB::transaction(function () use ($tenantId, $ownerUserId, $document, $description, $priority): PresetVersion {
                $version = ($this->createPreset)($tenantId, $ownerUserId, $document, $description, $priority);

                return ($this->activate)($version->presetId, $version->id);
            });
        } catch (InvalidPresetConfiguration $invalid) {
            throw $this->rejected($invalid);
        }
    }

    /**
     * @param  array<array-key, mixed>  $document
     *
     * @throws PresetDocumentRejected
     * @throws PresetArchived
     */
    public function update(string $presetId, string $editorUserId, array $document, ?string $description, int $priority): UpdatedPreset
    {
        try {
            return ($this->updatePreset)($presetId, $editorUserId, $document, $description, $priority);
        } catch (InvalidPresetConfiguration $invalid) {
            throw $this->rejected($invalid);
        }
    }

    /**
     * @return PresetVersion the first version of the copy
     *
     * @throws PresetDocumentRejected
     */
    public function duplicate(string $presetId, string $editorUserId): PresetVersion
    {
        try {
            return ($this->duplicatePreset)($presetId, $editorUserId);
        } catch (InvalidPresetConfiguration $invalid) {
            throw $this->rejected($invalid);
        }
    }

    /**
     * @param  array<array-key, mixed>  $document
     *
     * @throws PresetDocumentRejected
     * @throws PresetArchived
     */
    public function addVersion(string $presetId, string $editorUserId, array $document): SavedPresetVersion
    {
        $known = array_map(static fn (PresetVersion $version): string => $version->id, $this->presets->versionsOf($presetId));

        try {
            $version = ($this->createVersion)($presetId, $editorUserId, $document);
        } catch (InvalidPresetConfiguration $invalid) {
            throw $this->rejected($invalid);
        }

        return new SavedPresetVersion($version, ! in_array($version->id, $known, true));
    }

    /**
     * @param  array<array-key, mixed>  $document
     *
     * @throws PresetDocumentRejected
     */
    public function preview(array $document): PresetPreview
    {
        try {
            return $this->preview->forDocument($document);
        } catch (InvalidPresetConfiguration $invalid) {
            throw $this->rejected($invalid);
        }
    }

    private function rejected(InvalidPresetConfiguration $invalid): PresetDocumentRejected
    {
        return new PresetDocumentRejected($invalid->violations, $invalid->getMessage());
    }
}
