<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Domain\UnknownSource;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

final readonly class EloquentSourcePolicyRepository implements SourcePolicyRepository
{
    public function __construct(private SourcePolicyMapper $mapper) {}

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
            'polling_window' => $terms->pollingWindow?->toArray(),
            'effective_from' => $effectiveFrom,
            'effective_to' => null,
        ]);
        $record->save();

        $source->policy_status = $terms->status;
        $source->save();

        return $this->mapper->toDomain($source, $record->refresh());
    }

    private function lockSource(string $sourceCode): Source
    {
        return Source::query()->where('code', $sourceCode)->lockForUpdate()->first()
            ?? throw UnknownSource::withCode($sourceCode);
    }

    private function openPolicyOf(Source $source): ?SourcePolicy
    {
        $record = $source->policies()->whereNull('effective_to')->first();

        return $record === null ? null : $this->mapper->toDomain($source, $record);
    }
}
