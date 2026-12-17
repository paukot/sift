<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\ReferenceSignals;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\AcquisitionMethod;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Infrastructure\Parsing\ListFingerprint;
use App\Modules\Sources\Infrastructure\Parsing\NextDataExtractor;
use App\Shared\Clock\Clock;

/**
 * Adapter for Pracuj.pl: discovers offers on configured public keyword list
 * pages (`/praca/{keyword};kw` and `?pn={page}`, `__NEXT_DATA__`
 * `groupedOffers`), then reads each new, changed or stale offer's public page
 * for what the list does not show: every position level and work mode, the
 * workplace cities and the description. The offer page's fields win; the list
 * hints fill what the page lacks (the salary text, the publication date).
 *
 * Office days: not published (only a remote-work-allowed flag).
 */
final readonly class PracujPlAdapter implements SourceAdapter
{
    public const SOURCE_CODE = 'pracuj_pl';

    public const ADAPTER_VERSION = '2.1.0';

    public const PARSER_VERSION = '2.1.0';

    private const BASE_URL = 'https://www.pracuj.pl';

    private const MAX_SEEN_IN_CURSOR = 2000;

    /** List hints that move with every poll and stay out of the list fingerprint. */
    private const VOLATILE_HINTS = ['keyword', 'list_truncated', 'published_at', 'expires_at'];

    /**
     * @param  list<string>  $keywords
     */
    public function __construct(
        private SourceHttpClient $client,
        private NextDataExtractor $nextData,
        private GroupedOffersParser $parser,
        private OfferDetailParser $detailParser,
        private PracujPlCandidateMapper $mapper,
        private Clock $clock,
        private array $keywords,
        private int $pagesPerKeyword = 2,
        private int $maxFetchesPerRun = 40,
        private int $recheckAfterDays = 3,
    ) {}

    public function capabilities(): SourceCapabilities
    {
        return new SourceCapabilities(
            adapterVersion: self::ADAPTER_VERSION,
            acquisitionMethods: [AcquisitionMethod::Http],
            supportsIncrementalCursor: true,
            requiresDetailFetch: true,
            providesPublicationDate: true,
            providesExpiration: true,
            supportsRawRetention: true,
            supportsDescriptionRetention: true,
            allowsAiProcessing: false,
            safeRequestsPerMinute: 2,
            safeConcurrency: 1,
            maxDiscoveryPagesPerRun: max(1, count($this->keywords) * max(1, $this->pagesPerKeyword)),
            maxFetchesPerRun: max(0, $this->maxFetchesPerRun),
            recheckAfterDays: max(1, $this->recheckAfterDays),
        );
    }

    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        if ($this->keywords === [] || $this->pagesPerKeyword < 1) {
            return new DiscoveryPage([], null);
        }

        [$keywordIndex, $page, $seen] = $this->decodeCursor($cursor->position);

        if (! isset($this->keywords[$keywordIndex])) {
            return new DiscoveryPage([], null);
        }

        $keyword = $this->keywords[$keywordIndex];
        $url = $this->listUrl($keyword, $page);
        $response = $this->client->get($url);

        if (! $response->isSuccessful()) {
            throw new ParseChanged(
                'The Pracuj.pl list page returned HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'list_http_'.$response->status,
            );
        }

        $pageProps = $this->nextData->extractPageProps($response->body);
        $parsedList = $this->parser->parse($pageProps, $page, $this->pagesPerKeyword, $keyword);

        $seenMap = array_fill_keys($seen, true);
        $references = [];

        foreach ($parsedList->offers as $row) {
            if (isset($seenMap[$row->externalId])) {
                continue;
            }

            $seenMap[$row->externalId] = true;
            $hints = $row->toHints();
            $hints['list_fingerprint'] = ListFingerprint::of(self::ADAPTER_VERSION, array_diff_key($hints, array_flip(self::VOLATILE_HINTS)));
            $hints[ReferenceSignals::HINT] = (new ReferenceSignals($row->jobTitle, $row->technologies, $row->positionLevels))->toHint();
            $references[] = new ListingReference(
                sourceCode: self::SOURCE_CODE,
                externalId: $row->externalId,
                url: $row->canonicalUrl,
                hints: $hints,
                inScope: true,
            );
        }

        $nextCursor = $this->advanceCursor(
            $cursor,
            $keywordIndex,
            $page,
            $parsedList->hasNextPage && $parsedList->offers !== [],
            array_map(static fn (int|string $id): string => (string) $id, array_keys($seenMap)),
        );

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
                'The Pracuj.pl offer page answered HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'detail_http_'.$response->status,
            );
        }

        $data = [...$reference->hints, ...$this->detailParser->parse($response->body), 'list_truncated' => false];

        return new AcquiredListing(
            reference: $reference,
            provenance: new AcquisitionProvenance(
                sourceCode: self::SOURCE_CODE,
                canonicalUrl: $reference->url,
                acquiredAt: $this->clock->now()->toDateTimeImmutable(),
                policyVersion: $policy->version,
                adapterVersion: self::ADAPTER_VERSION,
                contentHash: hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            ),
            data: $data,
            rawBody: $response->body,
            httpStatus: $response->status,
            contentType: $response->contentType,
        );
    }

    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        return $this->mapper->map($listing, $context);
    }

    private function listUrl(string $keyword, int $page): string
    {
        $base = self::BASE_URL.'/praca/'.rawurlencode($keyword).';kw';

        return $page > 1 ? $base.'?pn='.$page : $base;
    }

    /**
     * @param  list<string>  $seen
     */
    private function advanceCursor(
        DiscoveryCursor $cursor,
        int $keywordIndex,
        int $page,
        bool $hasNextPage,
        array $seen,
    ): ?DiscoveryCursor {
        if ($hasNextPage && $page < $this->pagesPerKeyword) {
            return $cursor->advancedTo($this->encodeCursor($keywordIndex, $page + 1, $seen));
        }

        $nextKeywordIndex = $keywordIndex + 1;

        if (isset($this->keywords[$nextKeywordIndex])) {
            return $cursor->advancedTo($this->encodeCursor($nextKeywordIndex, 1, $seen));
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int, 2: list<string>}
     */
    private function decodeCursor(?string $position): array
    {
        if ($position === null || trim($position) === '') {
            return [0, 1, []];
        }

        $decoded = json_decode($position, true);

        if (! is_array($decoded)) {
            return [0, 1, []];
        }

        $keywordIndex = is_int($decoded['keyword_index'] ?? null) ? max(0, $decoded['keyword_index']) : 0;
        $page = is_int($decoded['page'] ?? null) ? max(1, $decoded['page']) : 1;
        $rawSeen = is_array($decoded['seen'] ?? null) ? $decoded['seen'] : [];
        $seen = array_values(array_map(
            static fn (int|string $id): string => (string) $id,
            array_filter($rawSeen, static fn (mixed $item): bool => is_string($item) || is_int($item)),
        ));

        return [$keywordIndex, $page, $seen];
    }

    /**
     * @param  list<string>  $seen
     */
    private function encodeCursor(int $keywordIndex, int $page, array $seen): string
    {
        return json_encode([
            'keyword_index' => $keywordIndex,
            'page' => $page,
            'seen' => array_slice($seen, -self::MAX_SEEN_IN_CURSOR),
        ], JSON_THROW_ON_ERROR);
    }
}
