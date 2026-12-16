<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;

/**
 * Loads public cluster snapshot facts and active source links for notification payloads.
 * Private user workflow notes and credentials are never accessed here.
 */
final readonly class ClusterNotificationDataLoader
{
    public function __construct(
        private ClusterRepository $clusters,
        private ListingDetailQuery $listings,
        private SourceCatalog $sources,
    ) {}

    /**
     * @return array{
     *     title: string,
     *     employer: string,
     *     employer_id: string|null,
     *     work_mode: string,
     *     location: string,
     *     salary_context: string,
     *     seniority: string,
     *     source_links: list<array{source_label: string, url: string}>,
     *     app_cluster_url: string
     * }|null
     */
    public function loadMatchContext(string $clusterId): ?array
    {
        $cluster = $this->clusters->find($clusterId);
        if ($cluster === null) {
            return null;
        }

        $memberIds = $this->clusters->memberListingIds($clusterId);
        if ($memberIds === []) {
            return null;
        }

        $sourcesById = $this->sourcesById();
        $details = [];
        foreach ($memberIds as $listingId) {
            $detail = $this->listings->find($listingId);
            if ($detail !== null) {
                $details[$listingId] = $detail;
            }
        }

        if ($details === []) {
            return null;
        }

        $representative = $details[$cluster->representativeListingId] ?? reset($details);
        $snapshot = $representative->currentSnapshot;
        if ($snapshot === null) {
            return null;
        }

        $liveMembers = array_values(array_filter(
            $details,
            static fn (ListingDetail $detail): bool => $detail->lifecycleStatus->isLive(),
        ));
        $linkMembers = $liveMembers !== [] ? $liveMembers : array_values($details);

        usort($linkMembers, static fn (ListingDetail $a, ListingDetail $b): int => [
            $a->id !== $cluster->representativeListingId,
            $a->firstSeenAt->getTimestamp(),
            $a->id,
        ] <=> [
            $b->id !== $cluster->representativeListingId,
            $b->firstSeenAt->getTimestamp(),
            $b->id,
        ]);

        $sourceLinks = [];
        foreach ($linkMembers as $member) {
            if (trim($member->canonicalUrl) === '') {
                continue;
            }

            $source = $sourcesById[$member->sourceId] ?? null;

            if ($this->forbidden($source, 'url')) {
                continue;
            }

            $sourceLinks[] = [
                'source_label' => $source !== null ? $source->name : 'Source',
                'url' => $member->canonicalUrl,
            ];
        }

        $origin = $sourcesById[$representative->sourceId] ?? null;

        return [
            'title' => $this->forbidden($origin, 'title') ? 'Title withheld by source policy' : $snapshot->title,
            'employer' => $representative->employer !== null && ! $this->forbidden($origin, 'employer') ? $representative->employer->canonicalName : 'Unknown employer',
            'employer_id' => $representative->employer?->id,
            'work_mode' => $this->formatWorkMode($snapshot->workMode),
            'location' => $this->formatLocation($this->forbidden($origin, 'location') ? [] : $snapshot->locations),
            'salary_context' => $this->formatSalaries($this->forbidden($origin, 'salary') ? [] : $snapshot->salaryRanges),
            'seniority' => $snapshot->seniorityName ?? 'Seniority unknown',
            'source_links' => $sourceLinks,
            'app_cluster_url' => url('/clusters/'.$cluster->id),
        ];
    }

    /**
     * @return list<array{source_label: string, url: string}>
     */
    public function activeSourceLinks(string $clusterId): array
    {
        $context = $this->loadMatchContext($clusterId);

        return $context['source_links'] ?? [];
    }

    /**
     * Whether the source's policy refuses this field, so it must not leave in a message.
     */
    private function forbidden(?SourceOverview $source, string $field): bool
    {
        return $source?->policy?->terms->permissions->forbidsMetadata($field) === true;
    }

    /**
     * @return array<string, SourceOverview>
     */
    private function sourcesById(): array
    {
        $byId = [];
        foreach ($this->sources->all() as $source) {
            $byId[$source->id] = $source;
        }

        return $byId;
    }

    private function formatWorkMode(?ListingWorkMode $mode): string
    {
        return match ($mode) {
            ListingWorkMode::Remote => 'Remote',
            ListingWorkMode::Hybrid => 'Hybrid',
            ListingWorkMode::Onsite => 'On-site',
            null => 'Work mode unknown',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $locations
     */
    private function formatLocation(array $locations): string
    {
        $labels = [];
        foreach ($locations as $location) {
            $candidate = $location['city'] ?? $location['raw'] ?? $location['country'] ?? null;
            if (is_string($candidate) && trim($candidate) !== '') {
                $labels[] = trim($candidate);
            }
        }

        $unique = array_values(array_unique($labels));

        return $unique !== [] ? implode(', ', array_slice($unique, 0, 2)) : 'Location unknown';
    }

    /**
     * @param  list<SalaryRangeSummary>  $ranges
     */
    private function formatSalaries(array $ranges): string
    {
        if ($ranges === []) {
            return 'Salary not disclosed';
        }

        $primary = $ranges[0];
        $contract = $primary->contractLabel ?? 'Salary';
        $rangeText = $this->formatRangeBounds($primary->amountMinMinor, $primary->amountMaxMinor);
        $tax = $primary->taxBasis->value;
        $period = $primary->period->value;
        $qualifier = $primary->isExplicit ? '' : ' (inferred)';

        return sprintf('%s %s %s %s/%s%s', $contract, $rangeText, $primary->currency, $tax, $period, $qualifier);
    }

    private function formatRangeBounds(?int $minMinor, ?int $maxMinor): string
    {
        if ($minMinor !== null && $maxMinor !== null && $minMinor !== $maxMinor) {
            return $this->formatMajor($minMinor).'-'.$this->formatMajor($maxMinor);
        }

        $single = $maxMinor ?? $minMinor ?? 0;

        return $this->formatMajor($single);
    }

    private function formatMajor(int $minor): string
    {
        if ($minor % 100 === 0) {
            return number_format(intdiv($minor, 100), 0, '.', '');
        }

        return number_format($minor / 100, 2, '.', '');
    }
}
