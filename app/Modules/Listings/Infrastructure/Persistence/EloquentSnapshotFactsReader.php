<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Application\Data\SnapshotSalaryFact;
use App\Modules\Listings\Application\Data\SnapshotTermFact;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SnapshotTerm;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentSnapshotFactsReader implements SnapshotFactsReader
{
    public function find(string $snapshotId): ?SnapshotFacts
    {
        $snapshot = ListingSnapshot::query()
            ->with(['listing', 'employer', 'salaryRanges', 'terms'])
            ->find($snapshotId);

        $listing = $snapshot?->listing;

        if ($snapshot === null || $listing === null) {
            return null;
        }

        return $this->toFacts(
            $snapshot,
            $listing,
            (string) DB::table('sources')->where('id', $listing->source_id)->value('code'),
            $this->lastMaterialChange($listing->id),
        );
    }

    public function currentFactsChunks(int $size): iterable
    {
        $sourceCodes = DB::table('sources')->pluck('code', 'id')->all();
        $listings = SourceListing::query()
            ->whereNotNull('current_snapshot_id')
            ->where('lifecycle_status', '!=', LifecycleStatus::Removed->value)
            ->orderBy('id');

        foreach ($listings->lazyById($size)->chunk($size) as $chunk) {
            $byId = $chunk->keyBy('id');
            $snapshots = ListingSnapshot::query()
                ->with(['employer', 'salaryRanges', 'terms'])
                ->whereIn('id', $chunk->pluck('current_snapshot_id')->all())
                ->get()
                ->keyBy('id');
            $material = $this->lastMaterialChanges(array_values(array_map(static fn (SourceListing $listing): string => $listing->id, $chunk->all())));
            $facts = [];

            foreach ($byId as $listing) {
                $snapshot = $snapshots->get($listing->current_snapshot_id);

                if ($snapshot === null) {
                    continue;
                }

                $facts[] = $this->toFacts($snapshot, $listing, (string) ($sourceCodes[$listing->source_id] ?? ''), $material[$listing->id] ?? null);
            }

            if ($facts !== []) {
                yield $facts;
            }
        }
    }

    private function toFacts(ListingSnapshot $snapshot, SourceListing $listing, string $sourceCode, ?DateTimeImmutable $lastMaterialChange): SnapshotFacts
    {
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
            lifecycleStatus: $listing->lifecycle_status,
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
            lastSeenAt: $listing->last_seen_at->toDateTimeImmutable(),
            lastMaterialChangeAt: $lastMaterialChange,
            salaries: $salaries,
            terms: $terms,
        );
    }

    public function currentForListings(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        $currentIds = SourceListing::query()
            ->whereIn('id', $listingIds)
            ->whereNotNull('current_snapshot_id')
            ->orderBy('id')
            ->pluck('current_snapshot_id', 'id');

        $facts = [];

        foreach ($currentIds as $listingId => $snapshotId) {
            $found = $this->find((string) $snapshotId);

            if ($found !== null) {
                $facts[(string) $listingId] = $found;
            }
        }

        return $facts;
    }

    private function lastMaterialChange(string $listingId): ?DateTimeImmutable
    {
        $latest = ListingChangeEvent::query()
            ->where('source_listing_id', $listingId)
            ->where('materiality', ChangeMateriality::Material->value)
            ->max('detected_at');

        return $latest === null ? null : new DateTimeImmutable((string) $latest);
    }

    /**
     * @param  list<string>  $listingIds
     * @return array<string, DateTimeImmutable>
     */
    private function lastMaterialChanges(array $listingIds): array
    {
        $rows = ListingChangeEvent::query()
            ->whereIn('source_listing_id', $listingIds)
            ->where('materiality', ChangeMateriality::Material->value)
            ->groupBy('source_listing_id')
            ->selectRaw('source_listing_id, max(detected_at) as latest')
            ->get();

        $latest = [];

        foreach ($rows as $row) {
            $latest[(string) $row->getAttribute('source_listing_id')] = new DateTimeImmutable((string) $row->getAttribute('latest'));
        }

        return $latest;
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
