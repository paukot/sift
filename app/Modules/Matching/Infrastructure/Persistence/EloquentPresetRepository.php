<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\NewPreset;
use App\Modules\Matching\Application\Data\NewPresetVersion;
use App\Modules\Matching\Application\Data\PresetSummary;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentPresetRepository implements PresetRepository
{
    public function __construct(private readonly PresetConfigurationParser $parser) {}

    public function insertPreset(NewPreset $preset): void
    {
        $now = now();

        RolePresetRecord::query()->insert([
            'id' => $preset->id,
            'tenant_id' => $preset->tenantId,
            'owner_user_id' => $preset->ownerUserId,
            'name' => $preset->name,
            'description' => $preset->description,
            'enabled' => true,
            'priority' => $preset->priority,
            'template_code' => $preset->templateCode,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function insertVersion(NewPresetVersion $version): void
    {
        RolePresetVersionRecord::query()->insert([
            'id' => $version->id,
            'preset_id' => $version->presetId,
            'version' => $version->version,
            'configuration' => $version->configuration->canonicalJson(),
            'configuration_hash' => $version->configuration->hash(),
            'matcher_version' => $version->matcherVersion,
            'ranking_version' => $version->rankingVersion,
            'created_by' => $version->createdBy,
            'created_at' => $version->createdAt,
        ]);
    }

    public function find(string $presetId): ?PresetSummary
    {
        $record = RolePresetRecord::query()->find($presetId);

        return $record === null ? null : $this->summary($record);
    }

    public function forOwner(string $ownerUserId, bool $includeArchived = false): array
    {
        return array_values(RolePresetRecord::query()
            ->where('owner_user_id', $ownerUserId)
            ->unless($includeArchived, fn (Builder $query) => $query->whereNull('archived_at'))
            ->orderBy('priority')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (RolePresetRecord $record): PresetSummary => $this->summary($record))
            ->all());
    }

    public function findByTemplate(string $tenantId, string $templateCode): ?PresetSummary
    {
        $record = RolePresetRecord::query()->where('tenant_id', $tenantId)->where('template_code', $templateCode)->first();

        return $record === null ? null : $this->summary($record);
    }

    public function lock(string $presetId): ?PresetSummary
    {
        $record = RolePresetRecord::query()->whereKey($presetId)->lockForUpdate()->first();

        return $record === null ? null : $this->summary($record);
    }

    public function findVersion(string $versionId): ?PresetVersion
    {
        $record = RolePresetVersionRecord::query()->find($versionId);

        return $record === null ? null : $this->version($record);
    }

    public function activeVersions(): array
    {
        $versions = RolePresetVersionRecord::query()
            ->whereIn('id', RolePresetRecord::query()->where('enabled', true)->whereNull('archived_at')->whereNotNull('active_version_id')
                // A deactivated account's presets match nothing.
                ->whereNotIn('owner_user_id', DB::table('users')->whereNotNull('deleted_at')->select('id'))
                ->select('active_version_id'))
            ->orderBy('preset_id')
            ->get();

        return array_values($versions->map(fn (RolePresetVersionRecord $record): PresetVersion => $this->version($record))->all());
    }

    public function latestVersion(string $presetId): ?PresetVersion
    {
        $record = RolePresetVersionRecord::query()->where('preset_id', $presetId)->orderByDesc('version')->first();

        return $record === null ? null : $this->version($record);
    }

    public function versionByHash(string $presetId, string $configurationHash): ?PresetVersion
    {
        $record = RolePresetVersionRecord::query()
            ->where('preset_id', $presetId)
            ->where('configuration_hash', $configurationHash)
            ->first();

        return $record === null ? null : $this->version($record);
    }

    public function versionsOf(string $presetId): array
    {
        return array_values(RolePresetVersionRecord::query()
            ->where('preset_id', $presetId)
            ->orderByDesc('version')
            ->get()
            ->map(fn (RolePresetVersionRecord $record): PresetVersion => $this->version($record))
            ->all());
    }

    public function versionsOfMany(array $presetIds): array
    {
        $versions = [];

        $records = RolePresetVersionRecord::query()->whereIn('preset_id', $presetIds)->orderByDesc('version')->get();

        foreach ($records as $record) {
            $versions[$record->preset_id][] = $this->version($record);
        }

        return $versions;
    }

    public function markActive(string $presetId, string $versionId, string $name, DateTimeImmutable $at): void
    {
        DB::update(
            'UPDATE role_preset_versions SET activated_at = COALESCE(activated_at, ?) WHERE id = ? AND preset_id = ?',
            [$at, $versionId, $presetId],
        );

        RolePresetRecord::query()->whereKey($presetId)->update([
            'active_version_id' => $versionId,
            'name' => $name,
            'updated_at' => $at,
        ]);
    }

    public function rename(string $presetId, string $name, DateTimeImmutable $at): void
    {
        RolePresetRecord::query()->whereKey($presetId)->update(['name' => $name, 'updated_at' => $at]);
    }

    public function updateDetails(string $presetId, ?string $description, int $priority, DateTimeImmutable $at): void
    {
        RolePresetRecord::query()->whereKey($presetId)->update(['description' => $description, 'priority' => $priority, 'updated_at' => $at]);
    }

    public function setEnabled(string $presetId, bool $enabled, DateTimeImmutable $at): void
    {
        RolePresetRecord::query()->whereKey($presetId)->update(['enabled' => $enabled, 'updated_at' => $at]);
    }

    public function archive(string $presetId, DateTimeImmutable $at): void
    {
        RolePresetRecord::query()->whereKey($presetId)->update(['archived_at' => $at, 'updated_at' => $at]);
    }

    private function summary(RolePresetRecord $record): PresetSummary
    {
        return new PresetSummary(
            id: $record->id,
            tenantId: $record->tenant_id,
            ownerUserId: $record->owner_user_id,
            name: $record->name,
            description: $record->description,
            enabled: $record->enabled,
            priority: $record->priority,
            activeVersionId: $record->active_version_id,
            templateCode: $record->template_code,
            archivedAt: $record->archived_at?->toDateTimeImmutable(),
        );
    }

    private function version(RolePresetVersionRecord $record): PresetVersion
    {
        return new PresetVersion(
            id: $record->id,
            presetId: $record->preset_id,
            version: $record->version,
            configuration: $this->parser->parse($record->configuration),
            configurationHash: $record->configuration_hash,
            matcherVersion: $record->matcher_version,
            rankingVersion: $record->ranking_version,
            createdBy: $record->created_by,
            createdAt: $record->created_at->toDateTimeImmutable(),
            activatedAt: $record->activated_at?->toDateTimeImmutable(),
        );
    }
}
