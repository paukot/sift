<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\AcquisitionMethod;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\RequestTarget;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Infrastructure\Parsing\ListFingerprint;
use App\Modules\Sources\Infrastructure\Parsing\SitemapEntry;
use App\Modules\Sources\Infrastructure\Parsing\SitemapParser;
use App\Shared\Clock\Clock;

/**
 * Policy-bound adapter for Just Join IT: official active-jobs sitemap discovery
 * followed by light public offer-page fetches for new and stale in-scope offers.
 * Never touches `/api/`.
 */
final readonly class JustJoinItAdapter implements SourceAdapter
{
    public const SOURCE_CODE = 'just_join_it';

    public const ADAPTER_VERSION = '1.1.0';

    public const PARSER_VERSION = '1.1.0';

    public const SITEMAP_INDEX_URL = 'https://justjoin.it/sitemaps/active-jobs.xml';

    public const MAX_RESPONSE_BYTES = 8 * 1024 * 1024;

    /**
     * @param  list<string>  $inScopeCategories
     */
    public function __construct(
        private SourceHttpClient $client,
        private SitemapParser $sitemapParser,
        private OfferPageParser $offerPageParser,
        private JustJoinItCandidateMapper $mapper,
        private Clock $clock,
        private array $inScopeCategories,
        private int $maxFetchesPerRun = 40,
        private int $recheckAfterDays = 3,
        private int $maxPartsPerRun = 10,
    ) {}

    public function capabilities(): SourceCapabilities
    {
        return new SourceCapabilities(
            adapterVersion: self::ADAPTER_VERSION,
            acquisitionMethods: [AcquisitionMethod::Sitemap, AcquisitionMethod::Http],
            supportsIncrementalCursor: true,
            requiresDetailFetch: true,
            providesPublicationDate: true,
            providesExpiration: true,
            supportsRawRetention: false,
            supportsDescriptionRetention: true,
            allowsAiProcessing: false,
            safeRequestsPerMinute: 2,
            safeConcurrency: 1,
            maxDiscoveryPagesPerRun: max(1, $this->maxPartsPerRun) + 1,
            maxFetchesPerRun: max(0, $this->maxFetchesPerRun),
            recheckAfterDays: max(1, $this->recheckAfterDays),
            maxResponseBytes: self::MAX_RESPONSE_BYTES,
        );
    }

    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        if ($cursor->position === null) {
            return $this->discoverIndex($cursor, $policy);
        }

        $queue = $this->decodeCursorQueue($cursor->position);

        if ($queue === []) {
            return new DiscoveryPage([], null);
        }

        $partUrl = array_shift($queue);

        if (! $this->isUrlPermitted($partUrl, $policy)) {
            throw new ParseChanged(
                'The queued sitemap part URL is not permitted by policy.',
                self::SOURCE_CODE,
                'sitemap_part_disallowed',
            );
        }

        $response = $this->client->get($partUrl);

        if (! $response->isSuccessful()) {
            throw new ParseChanged(
                'The sitemap part returned HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'sitemap_http_'.$response->status,
            );
        }

        $parsed = $this->sitemapParser->parse(
            $response->body,
            $policy->terms->allowedHosts,
            self::SOURCE_CODE,
            self::MAX_RESPONSE_BYTES,
        );

        if ($parsed->kind !== SitemapParser::KIND_URLSET) {
            throw new ParseChanged(
                'Expected a sitemap <urlset> document for part discovery.',
                self::SOURCE_CODE,
                'sitemap_unexpected_kind',
            );
        }

        $references = $this->referencesFromEntries($parsed->entries, $policy);

        $nextCursor = $queue === [] ? null : $cursor->advancedTo(implode("\n", $queue));

        return new DiscoveryPage($references, $nextCursor);
    }

    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing
    {
        $response = $this->client->get($reference->url);

        if ($response->status === 404 || $response->status === 410) {
            throw new ListingUnavailable($response->status, self::SOURCE_CODE);
        }

        if (! $response->isSuccessful()) {
            throw new ParseChanged(
                'The offer detail page answered HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'detail_http_'.$response->status,
            );
        }

        $parsed = $this->offerPageParser->parse($response->body);

        return new AcquiredListing(
            reference: $reference,
            provenance: new AcquisitionProvenance(
                sourceCode: self::SOURCE_CODE,
                canonicalUrl: $reference->url,
                acquiredAt: $this->clock->now()->toDateTimeImmutable(),
                policyVersion: $policy->version,
                adapterVersion: self::ADAPTER_VERSION,
                contentHash: hash('sha256', json_encode($parsed->toArray(), JSON_THROW_ON_ERROR)),
            ),
            data: $parsed->toArray(),
            rawBody: $response->body,
            httpStatus: $response->status,
            contentType: $response->contentType,
        );
    }

    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        return $this->mapper->map($listing, $context);
    }

    /**
     * @throws ParseChanged
     */
    private function discoverIndex(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        $response = $this->client->get(self::SITEMAP_INDEX_URL);

        if (! $response->isSuccessful()) {
            throw new ParseChanged(
                'The sitemap index returned HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'sitemap_index_http_'.$response->status,
            );
        }

        $parsed = $this->sitemapParser->parse(
            $response->body,
            $policy->terms->allowedHosts,
            self::SOURCE_CODE,
            self::MAX_RESPONSE_BYTES,
        );

        if ($parsed->kind === SitemapParser::KIND_URLSET) {
            $references = $this->referencesFromEntries($parsed->entries, $policy);

            return new DiscoveryPage($references, null);
        }

        $partUrls = [];

        foreach ($parsed->entries as $entry) {
            if ($this->isUrlPermitted($entry->loc, $policy) && ! in_array($entry->loc, $partUrls, true)) {
                $partUrls[] = $entry->loc;
            }
        }

        $bounded = array_slice($partUrls, 0, max(1, $this->maxPartsPerRun));
        $nextCursor = $bounded === [] ? null : $cursor->advancedTo(implode("\n", $bounded));

        return new DiscoveryPage([], $nextCursor);
    }

    /**
     * @param  list<SitemapEntry>  $entries
     * @return list<ListingReference>
     */
    private function referencesFromEntries(array $entries, SourcePolicy $policy): array
    {
        $references = [];
        $seenIds = [];
        $normalizedCategories = array_map(strtolower(...), $this->inScopeCategories);

        foreach ($entries as $entry) {
            if (! $this->isUrlPermitted($entry->loc, $policy)) {
                continue;
            }

            $externalId = $this->extractOfferSlug($entry->loc);

            if ($externalId === null || isset($seenIds[$externalId])) {
                continue;
            }

            $seenIds[$externalId] = true;
            $hints = [...SlugHints::extract($externalId, $entry->lastmod), 'list_fingerprint' => ListFingerprint::of(self::ADAPTER_VERSION, ['id' => $externalId])];
            $inScope = $hints['category'] !== null && in_array($hints['category'], $normalizedCategories, true);

            $references[] = new ListingReference(
                sourceCode: self::SOURCE_CODE,
                externalId: $externalId,
                url: $entry->loc,
                hints: $hints,
                inScope: $inScope,
            );
        }

        return $references;
    }

    /**
     * @return list<string>
     */
    private function decodeCursorQueue(string $position): array
    {
        $lines = array_map(trim(...), explode("\n", $position));

        return array_values(array_filter($lines, static fn (string $url): bool => $url !== ''));
    }

    private function isUrlPermitted(string $url, SourcePolicy $policy): bool
    {
        $target = RequestTarget::fromUrl($url);

        if ($target === null) {
            return false;
        }

        $terms = $policy->terms;

        return $terms->allowsHost($target->host)
            && ! $terms->forbidsPath($target)
            && $terms->allowsPath($target);
    }

    private function extractOfferSlug(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || isset($parts['query'])) {
            return null;
        }

        $path = $parts['path'] ?? '';

        if (preg_match('#^/job-offer/([^/?\#]+)$#', $path, $matches) !== 1) {
            return null;
        }

        $slug = trim($matches[1]);

        return $slug === '' ? null : $slug;
    }
}
