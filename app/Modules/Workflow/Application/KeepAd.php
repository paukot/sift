<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Data\CurrentSnapshotDetail;
use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\Data\SnapshotTermDetail;
use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Workflow\Application\Contracts\KeptAdRepository;
use App\Modules\Workflow\Application\Data\KeptAd;
use App\Shared\Clock\Clock;

/**
 * Copies the ad a user applied to into their own records, because boards take
 * ads down and the stored text expires. The ad is the one they applied through
 * when it still has its text, otherwise the first of the vacancy that has. A
 * copy with the text is never replaced by one without it.
 */
final readonly class KeepAd
{
    public function __construct(
        private ClusterRepository $clusters,
        private ListingDetailQuery $listings,
        private SourceCatalog $sources,
        private KeptAdRepository $ads,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $listingId  the listing the user applied through, when known
     * @param  bool  $onlyWithText  leaves the application without a copy when no listing has its text any more
     * @return bool whether a copy was stored
     */
    public function __invoke(string $userId, string $clusterId, ?string $listingId, bool $onlyWithText = false): bool
    {
        $listing = $this->listing($clusterId, $listingId);
        $snapshot = $listing?->currentSnapshot;

        if ($listing === null || $snapshot === null || ($onlyWithText && ! self::hasText($snapshot))) {
            return false;
        }

        if (! self::hasText($snapshot) && ($this->ads->find($userId, $clusterId)->description ?? '') !== '') {
            return false;
        }

        $this->ads->put(new KeptAd(
            userId: $userId,
            clusterId: $clusterId,
            sourceName: $this->sourceName($listing->sourceId),
            url: $listing->canonicalUrl,
            title: $snapshot->title,
            company: $listing->employer?->canonicalName,
            workMode: $snapshot->workMode?->value,
            locations: $snapshot->locations,
            salaries: array_map(static fn (SalaryRangeSummary $range): array => [
                'contractLabel' => $range->contractLabel,
                'minMinor' => $range->amountMinMinor,
                'maxMinor' => $range->amountMaxMinor,
                'currency' => $range->currency,
                'period' => $range->period->value,
                'taxBasis' => $range->taxBasis->value,
                'isExplicit' => $range->isExplicit,
            ], $snapshot->salaryRanges),
            skills: array_map(static fn (SnapshotTermDetail $term): array => ['name' => $term->displayName, 'requirement' => $term->requirement->value], $snapshot->termsByRelation['skill'] ?? []),
            description: self::hasText($snapshot) ? $snapshot->description : null,
            keptAt: $this->clock->now()->toDateTimeImmutable(),
        ));

        return true;
    }

    private function listing(string $clusterId, ?string $appliedThrough): ?ListingDetail
    {
        $order = array_filter([$appliedThrough, $this->clusters->representativeListingIds([$clusterId])[$clusterId] ?? null, ...$this->clusters->memberListingIds($clusterId)]);
        $fallback = null;

        foreach (array_unique($order) as $id) {
            $listing = $this->listings->find($id);

            if ($listing?->currentSnapshot === null) {
                continue;
            }

            if (self::hasText($listing->currentSnapshot)) {
                return $listing;
            }

            $fallback ??= $listing;
        }

        return $fallback;
    }

    private static function hasText(CurrentSnapshotDetail $snapshot): bool
    {
        return $snapshot->description !== null && trim($snapshot->description) !== '';
    }

    private function sourceName(string $sourceId): string
    {
        foreach ($this->sources->all() as $source) {
            if ($source->id === $sourceId) {
                return ($source->policy->terms->showSourceName ?? true) ? $source->name : 'Original listing';
            }
        }

        return 'Original listing';
    }
}
