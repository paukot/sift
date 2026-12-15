<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Application\Data\SnapshotSalaryFact;
use App\Modules\Listings\Application\Data\SnapshotTermFact;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SnapshotTerm;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Support\Facades\DB;

final class EloquentSnapshotFactsReader implements SnapshotFactsReader
{
    public function find(string $snapshotId): ?SnapshotFacts
    {
        $snapshot = ListingSnapshot::query()
            ->with(['listing', 'employer', 'salaryRanges', 'terms'])
            ->find($snapshotId);

        if ($snapshot === null) {
            return null;
        }

        $listing = $snapshot->listing;

        if ($listing === null) {
            return null;
        }

        $sourceCode = (string) DB::table('sources')->where('id', $listing->source_id)->value('code');

        $salaries = array_values($snapshot->salaryRanges
            ->sortBy('id')
            ->map(static fn (SalaryRange $range): SnapshotSalaryFact => new SnapshotSalaryFact(
                minMinor: $range->amount_min_minor,
                maxMinor: $range->amount_max_minor,
                currency: $range->currency,
                period: $range->period,
                taxBasis: $range->tax_basis,
                contractTermId: $range->contract_term_id,
            ))
            ->all());

        $terms = array_values($snapshot->terms
            ->sortBy('id')
            ->map(static fn (SnapshotTerm $term): SnapshotTermFact => new SnapshotTermFact(
                termId: $term->term_id,
                relation: $term->relation,
                requirement: $term->requirement,
            ))
            ->all());

        return new SnapshotFacts(
            snapshotId: $snapshot->id,
            listingId: $listing->id,
            sourceId: $listing->source_id,
            sourceCode: $sourceCode,
            isCurrent: $listing->current_snapshot_id === $snapshot->id,
            contentHash: $snapshot->content_hash,
            hashVersion: $snapshot->hash_version,
            dictionaryVersion: $snapshot->dictionary_version,
            title: $snapshot->title,
            roleTermId: $snapshot->role_term_id,
            seniorityTermId: $snapshot->seniority_term_id,
            workMode: $snapshot->work_mode,
            officeFrequency: $snapshot->office_frequency,
            locations: $snapshot->locations,
            languages: $snapshot->languages,
            employerName: $snapshot->employer?->canonical_name,
            employerIsAgency: $snapshot->employer?->is_agency,
            publishedAt: ($snapshot->published_at ?? $listing->published_at)?->toDateTimeImmutable(),
            firstSeenAt: $listing->first_seen_at->toDateTimeImmutable(),
            salaries: $salaries,
            terms: $terms,
        );
    }

    public function currentSnapshotIdChunks(int $size): iterable
    {
        $query = SourceListing::query()
            ->whereNotNull('current_snapshot_id')
            ->where('lifecycle_status', '!=', LifecycleStatus::Removed->value)
            ->orderBy('id');

        $chunk = [];

        foreach ($query->select(['id', 'current_snapshot_id'])->lazyById($size) as $listing) {
            $chunk[] = (string) $listing->current_snapshot_id;

            if (count($chunk) === $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }
}
