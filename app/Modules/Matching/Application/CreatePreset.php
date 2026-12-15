<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\NewPreset;
use App\Modules\Matching\Application\Data\NewPresetVersion;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a preset together with its first version. The new preset is not
 * active: activating is a separate, deliberate step (ActivatePresetVersion), so
 * a preset can be previewed before it influences anything.
 */
final readonly class CreatePreset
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
     */
    public function __invoke(string $tenantId, string $ownerUserId, array $document, ?string $description = null, int $priority = 100, ?string $templateCode = null): PresetVersion
    {
        $configuration = $this->parser->parse($document);
        $this->termChecker->assertKnown($configuration);

        $now = $this->clock->now()->toDateTimeImmutable();
        $presetId = (string) Str::uuid7();
        $versionId = (string) Str::uuid7();

        DB::transaction(function () use ($tenantId, $ownerUserId, $configuration, $description, $priority, $templateCode, $presetId, $versionId, $now): void {
            $this->presets->insertPreset(new NewPreset($presetId, $tenantId, $ownerUserId, $configuration->name, $description, $priority, $templateCode));
            $this->presets->insertVersion(new NewPresetVersion(
                id: $versionId,
                presetId: $presetId,
                version: 1,
                configuration: $configuration,
                matcherVersion: MatchingVersions::MATCHER,
                rankingVersion: MatchingVersions::RANKING,
                createdBy: $ownerUserId,
                createdAt: $now,
            ));
        });

        return $this->presets->findVersion($versionId) ?? throw new \LogicException('The created preset version cannot be read back.');
    }
}
