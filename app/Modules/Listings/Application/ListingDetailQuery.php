<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Data\CurrentSnapshotDetail;
use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\Data\SnapshotTermDetail;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\Data\TermRef;

/**
 * Query service for full inspection of one listing including current snapshot,
 * snapshot history with change events, observations, status history, and resolved
 * taxonomy terms.
 */
final readonly class ListingDetailQuery
{
    public function __construct(
        private ListingReadRepository $listings,
        private TaxonomyTermLookup $terms,
    ) {}

    public function find(string $listingId): ?ListingDetail
    {
        $detail = $this->listings->findDetail($listingId);

        if ($detail === null || $detail->currentSnapshot === null) {
            return $detail;
        }

        $current = $detail->currentSnapshot;
        $termIds = $this->collectTermIds($current);
        $resolvedTerms = $this->terms->termsByIds($termIds);

        return new ListingDetail(
            id: $detail->id,
            sourceId: $detail->sourceId,
            externalId: $detail->externalId,
            canonicalUrl: $detail->canonicalUrl,
            lifecycleStatus: $detail->lifecycleStatus,
            missingRunCount: $detail->missingRunCount,
            firstSeenAt: $detail->firstSeenAt,
            lastSeenAt: $detail->lastSeenAt,
            lastCheckedAt: $detail->lastCheckedAt,
            lastDetailFetchedAt: $detail->lastDetailFetchedAt,
            publishedAt: $detail->publishedAt,
            expiresAt: $detail->expiresAt,
            removedAt: $detail->removedAt,
            reactivatedAt: $detail->reactivatedAt,
            employer: $detail->employer,
            currentSnapshot: $this->enrichSnapshot($current, $resolvedTerms),
            snapshots: $detail->snapshots,
            observations: $detail->observations,
            statusEvents: $detail->statusEvents,
        );
    }

    /**
     * @return list<string>
     */
    private function collectTermIds(CurrentSnapshotDetail $snapshot): array
    {
        $ids = [];

        if ($snapshot->roleTermId !== null) {
            $ids[] = $snapshot->roleTermId;
        }

        if ($snapshot->seniorityTermId !== null) {
            $ids[] = $snapshot->seniorityTermId;
        }

        foreach ($snapshot->salaryRanges as $range) {
            if ($range->contractTermId !== null) {
                $ids[] = $range->contractTermId;
            }
        }

        foreach ($snapshot->termsByRelation as $terms) {
            foreach ($terms as $term) {
                $ids[] = $term->termId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, TermRef>  $resolvedTerms
     */
    private function enrichSnapshot(CurrentSnapshotDetail $snapshot, array $resolvedTerms): CurrentSnapshotDetail
    {
        $role = $snapshot->roleTermId === null ? null : ($resolvedTerms[$snapshot->roleTermId] ?? null);
        $seniority = $snapshot->seniorityTermId === null ? null : ($resolvedTerms[$snapshot->seniorityTermId] ?? null);

        $salaries = array_map(
            static function (SalaryRangeSummary $range) use ($resolvedTerms): SalaryRangeSummary {
                $term = $range->contractTermId === null ? null : ($resolvedTerms[$range->contractTermId] ?? null);

                return new SalaryRangeSummary(
                    id: $range->id,
                    contractTermId: $range->contractTermId,
                    contractLabel: $range->contractLabel ?? $term?->displayName,
                    amountMinMinor: $range->amountMinMinor,
                    amountMaxMinor: $range->amountMaxMinor,
                    currency: $range->currency,
                    period: $range->period,
                    taxBasis: $range->taxBasis,
                    isExplicit: $range->isExplicit,
                );
            },
            $snapshot->salaryRanges,
        );

        $termsByRelation = [];

        foreach ($snapshot->termsByRelation as $relation => $terms) {
            $enrichedTerms = array_map(
                static function (SnapshotTermDetail $term) use ($resolvedTerms): SnapshotTermDetail {
                    $ref = $resolvedTerms[$term->termId] ?? null;

                    return new SnapshotTermDetail(
                        termId: $term->termId,
                        code: $ref->code ?? $term->termId,
                        displayName: $ref->displayName ?? $term->termId,
                        relation: $term->relation,
                        requirement: $term->requirement,
                        confidence: $term->confidence,
                        evidence: $term->evidence,
                    );
                },
                $terms,
            );

            usort(
                $enrichedTerms,
                static fn (SnapshotTermDetail $a, SnapshotTermDetail $b): int => [$b->confidence, $a->displayName] <=> [$a->confidence, $b->displayName],
            );

            $termsByRelation[$relation] = $enrichedTerms;
        }

        return new CurrentSnapshotDetail(
            id: $snapshot->id,
            snapshotNumber: $snapshot->snapshotNumber,
            observedAt: $snapshot->observedAt,
            validFrom: $snapshot->validFrom,
            validTo: $snapshot->validTo,
            title: $snapshot->title,
            normalizedTitle: $snapshot->normalizedTitle,
            description: $snapshot->description,
            roleTermId: $snapshot->roleTermId,
            roleName: $role?->displayName,
            seniorityTermId: $snapshot->seniorityTermId,
            seniorityName: $seniority?->displayName,
            workMode: $snapshot->workMode,
            officeFrequency: $snapshot->officeFrequency,
            locations: $snapshot->locations,
            languages: $snapshot->languages,
            warnings: $snapshot->warnings,
            adapterVersion: $snapshot->adapterVersion,
            parserVersion: $snapshot->parserVersion,
            normalizerVersion: $snapshot->normalizerVersion,
            dictionaryVersion: $snapshot->dictionaryVersion,
            hashVersion: $snapshot->hashVersion,
            policyVersion: $snapshot->policyVersion,
            contentHash: $snapshot->contentHash,
            shortContentHash: $snapshot->shortContentHash,
            salaryRanges: $salaries,
            termsByRelation: $termsByRelation,
            workModes: $snapshot->workModes,
            seniorityNames: $this->seniorityNames($termsByRelation['seniority'] ?? [], $seniority?->displayName),
        );
    }

    /**
     * Every seniority level by name, the primary (lowest) one first.
     *
     * @param  list<SnapshotTermDetail>  $terms
     * @return list<string>
     */
    private function seniorityNames(array $terms, ?string $primary): array
    {
        $names = $primary === null ? [] : [$primary];

        foreach ($terms as $term) {
            if (! in_array($term->displayName, $names, true)) {
                $names[] = $term->displayName;
            }
        }

        return $names;
    }
}
