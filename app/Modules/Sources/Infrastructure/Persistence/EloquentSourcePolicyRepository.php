<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Domain\UnknownSource;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

final class EloquentSourcePolicyRepository implements SourcePolicyRepository
{
    public function effectivePolicy(string $sourceCode): ?SourcePolicy
    {
        $source = Source::query()->where('code', $sourceCode)->first();

        return $source === null ? null : $this->openPolicyOf($source);
    }

    public function lockOpenPolicy(string $sourceCode): ?SourcePolicy
    {
        return $this->openPolicyOf($this->lockSource($sourceCode));
    }

    public function closeOpenVersion(SourcePolicy $open, DateTimeImmutable $closedAt): void
    {
        $record = SourcePolicyRecord::query()->findOrFail($open->policyId);
        $record->effective_to = CarbonImmutable::instance($closedAt);
        $record->save();
    }

    public function insertNextVersion(string $sourceCode, SourcePolicyTerms $terms, DateTimeImmutable $effectiveFrom): SourcePolicy
    {
        $source = $this->lockSource($sourceCode);
        $nextVersion = (int) SourcePolicyRecord::query()->where('source_id', $source->id)->max('version') + 1;

        $record = new SourcePolicyRecord([
            'source_id' => $source->id,
            'version' => $nextVersion,
            'status' => $terms->status,
            'acquisition_method' => $terms->acquisitionMethod,
            'automated_access_allowed' => $terms->permissions->automatedAccess,
            'store_raw_body_allowed' => $terms->permissions->storeRawBody,
            'store_description_allowed' => $terms->permissions->storeDescription,
            'display_description_allowed' => $terms->permissions->displayDescriptionLocally,
            'third_party_ai_allowed' => $terms->permissions->thirdPartyAi,
            'metadata_permissions' => array_map(
                static fn (MetadataPermission $permission): string => $permission->value,
                $terms->permissions->metadata,
            ),
            'allowed_hosts' => $terms->allowedHosts,
            'allowed_paths' => array_map(static fn (AllowedPath $path): array => $path->toArray(), $terms->allowedPaths),
            'forbidden_paths' => $terms->forbiddenPaths,
            'robots_signals' => $terms->robotsSignals,
            'requests_per_minute' => $terms->requestsPerMinute,
            'max_concurrency' => $terms->maxConcurrency,
            'raw_retention_days' => $terms->rawBodyRetentionDays,
            'normalized_retention_days' => $terms->normalizedHistoryRetentionDays,
            'attribution' => [
                'link_back_required' => $terms->linkBackRequired,
                'show_source_name' => $terms->showSourceName,
            ],
            'robots_reviewed_at' => $terms->robotsReviewedAt,
            'terms_reviewed_at' => $terms->termsReviewedAt,
            'next_review_at' => $terms->nextReviewAt,
            'reviewer' => $terms->reviewer,
            'decision_notes' => $terms->decisionNotes,
            'effective_from' => $effectiveFrom,
            'effective_to' => null,
        ]);
        $record->save();

        $source->policy_status = $terms->status;
        $source->save();

        return $this->toDomain($source, $record->refresh());
    }

    private function lockSource(string $sourceCode): Source
    {
        return Source::query()->where('code', $sourceCode)->lockForUpdate()->first()
            ?? throw UnknownSource::withCode($sourceCode);
    }

    private function openPolicyOf(Source $source): ?SourcePolicy
    {
        $record = $source->policies()->whereNull('effective_to')->first();

        return $record === null ? null : $this->toDomain($source, $record);
    }

    private function toDomain(Source $source, SourcePolicyRecord $record): SourcePolicy
    {
        $terms = new SourcePolicyTerms(
            status: $record->status,
            acquisitionMethod: $record->acquisition_method,
            permissions: new SourcePermissions(
                automatedAccess: $record->automated_access_allowed,
                storeRawBody: $record->store_raw_body_allowed,
                storeDescription: $record->store_description_allowed,
                displayDescriptionLocally: $record->display_description_allowed,
                thirdPartyAi: $record->third_party_ai_allowed,
                metadata: array_map(
                    static fn (string $value): MetadataPermission => MetadataPermission::from($value),
                    $record->metadata_permissions,
                ),
            ),
            allowedHosts: $record->allowed_hosts,
            allowedPaths: array_map(
                static fn (array $path): AllowedPath => new AllowedPath($path['host'], $path['path']),
                $record->allowed_paths,
            ),
            forbiddenPaths: $record->forbidden_paths,
            robotsSignals: $record->robots_signals,
            requestsPerMinute: $record->requests_per_minute,
            maxConcurrency: $record->max_concurrency,
            rawBodyRetentionDays: $record->raw_retention_days,
            normalizedHistoryRetentionDays: $record->normalized_retention_days,
            linkBackRequired: $record->attribution['link_back_required'],
            showSourceName: $record->attribution['show_source_name'],
            robotsReviewedAt: $record->robots_reviewed_at,
            termsReviewedAt: $record->terms_reviewed_at,
            nextReviewAt: $record->next_review_at,
            reviewer: $record->reviewer,
            decisionNotes: $record->decision_notes,
        );

        return new SourcePolicy(
            policyId: $record->id,
            sourceCode: $source->code,
            sourceEnabled: $source->enabled,
            version: $record->version,
            effectiveFrom: $record->effective_from,
            effectiveTo: $record->effective_to,
            terms: $terms,
        );
    }
}
