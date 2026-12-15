<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;

/**
 * Builds the domain policy from its row. Shared by the policy repository and
 * the read-only source catalog so both describe a version identically.
 */
final class SourcePolicyMapper
{
    public function toDomain(Source $source, SourcePolicyRecord $record): SourcePolicy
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
            pollingWindow: $record->polling_window === null ? null : PollingWindow::fromArray($record->polling_window),
        );

        return new SourcePolicy(
            policyId: $record->id,
            sourceCode: $source->code,
            sourceEnabled: $source->enabled,
            version: $record->version,
            effectiveFrom: $record->effective_from,
            effectiveTo: $record->effective_to,
            terms: $terms,
            circuit: $this->circuitOf($source),
        );
    }

    public function circuitOf(Source $source): CircuitSnapshot
    {
        return new CircuitSnapshot(
            state: $source->circuit_state ?? CircuitState::Closed,
            openedAt: $source->circuit_opened_at?->toDateTimeImmutable(),
            reason: $source->circuit_reason,
            cooldownSeconds: $source->circuit_cooldown_seconds,
            consecutiveFailedRuns: (int) ($source->consecutive_failed_runs ?? 0),
            consecutiveParseFailureRuns: (int) ($source->consecutive_parse_failure_runs ?? 0),
            consecutiveEmptyRuns: (int) ($source->consecutive_empty_runs ?? 0),
            hasDiscoveredListings: (bool) ($source->has_discovered_listings ?? false),
        );
    }
}
