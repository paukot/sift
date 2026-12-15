<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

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
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;

/**
 * Inline adapter for No Fluff Jobs: reads SSR public list pages (`/pl/{slug}`
 * with bounded cumulative `?page=N`) without fetching detail pages or reading
 * the embedded `serverApp-state` transfer JSON.
 */
final readonly class NoFluffJobsAdapter implements SourceAdapter
{
    public const SOURCE_CODE = 'no_fluff_jobs';

    public const ADAPTER_VERSION = '1.0.0';

    public const PARSER_VERSION = '1.0.0';

    private const BASE_URL = 'https://nofluffjobs.com';

    private const MAX_SEEN_IN_CURSOR = 2000;

    /**
     * @param  list<string>  $listSlugs
     */
    public function __construct(
        private SourceHttpClient $client,
        private ListPageParser $parser,
        private NoFluffJobsCandidateMapper $mapper,
        private Clock $clock,
        private array $listSlugs,
        private int $pagesPerList = 3,
    ) {}

    public function capabilities(): SourceCapabilities
    {
        $pageBudget = max(1, count($this->listSlugs) * max(1, $this->pagesPerList));

        return new SourceCapabilities(
            adapterVersion: self::ADAPTER_VERSION,
            acquisitionMethods: [AcquisitionMethod::Http],
            supportsIncrementalCursor: true,
            requiresDetailFetch: false,
            providesPublicationDate: false,
            providesExpiration: false,
            supportsRawRetention: false,
            supportsDescriptionRetention: false,
            allowsAiProcessing: false,
            safeRequestsPerMinute: 2,
            safeConcurrency: 1,
            maxDiscoveryPagesPerRun: $pageBudget,
        );
    }

    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        if ($this->listSlugs === []) {
            return new DiscoveryPage([], null);
        }

        [$listIndex, $pageNumber, $listSeen, $runSeen] = $this->decodeCursor($cursor->position);

        if (! isset($this->listSlugs[$listIndex])) {
            return new DiscoveryPage([], null);
        }

        $slug = $this->listSlugs[$listIndex];
        $url = $this->listUrl($slug, $pageNumber);
        $response = $this->client->get($url);

        if (! $response->isSuccessful()) {
            throw new ParseChanged(
                'The No Fluff Jobs list page returned HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'list_http_'.$response->status,
            );
        }

        $cards = $this->parser->parse($response->body, $slug);

        $listSeenMap = array_fill_keys($listSeen, true);
        $runSeenMap = array_fill_keys($runSeen, true);
        $newOnList = 0;
        $references = [];

        foreach ($cards as $card) {
            if (! isset($listSeenMap[$card->externalId])) {
                $newOnList++;
                $listSeenMap[$card->externalId] = true;
            }

            if (isset($runSeenMap[$card->externalId])) {
                continue;
            }

            $runSeenMap[$card->externalId] = true;
            $references[] = new ListingReference(
                sourceCode: self::SOURCE_CODE,
                externalId: $card->externalId,
                url: $card->url,
                hints: $card->toHints(),
                inScope: true,
            );
        }

        $nextCursor = $this->nextCursor(
            $cursor,
            $listIndex,
            $pageNumber,
            $newOnList,
            array_keys($listSeenMap),
            array_keys($runSeenMap),
        );

        return new DiscoveryPage($references, $nextCursor);
    }

    /**
     * Inline source: reads normalized card fields from `reference->hints` and
     * performs zero network requests.
     */
    public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing
    {
        return new AcquiredListing(
            reference: $reference,
            provenance: new AcquisitionProvenance(
                sourceCode: self::SOURCE_CODE,
                canonicalUrl: $reference->url,
                acquiredAt: $this->clock->now()->toDateTimeImmutable(),
                policyVersion: $policy->version,
                adapterVersion: self::ADAPTER_VERSION,
                contentHash: hash('sha256', json_encode($reference->hints, JSON_THROW_ON_ERROR)),
            ),
            data: $reference->hints,
            rawBody: null,
            httpStatus: null,
            contentType: null,
        );
    }

    public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
    {
        return $this->mapper->map($listing, $context);
    }

    private function listUrl(string $slug, int $pageNumber): string
    {
        $base = self::BASE_URL.'/pl/'.ltrim($slug, '/');

        return $pageNumber <= 1 ? $base : $base.'?page='.$pageNumber;
    }

    /**
     * @param  list<string>  $listSeen
     * @param  list<string>  $runSeen
     */
    private function nextCursor(
        DiscoveryCursor $cursor,
        int $listIndex,
        int $pageNumber,
        int $newOnList,
        array $listSeen,
        array $runSeen,
    ): ?DiscoveryCursor {
        $canAdvancePage = $newOnList > 0 && $pageNumber < max(1, $this->pagesPerList);

        if ($canAdvancePage) {
            return $cursor->advancedTo($this->encodeCursor($listIndex, $pageNumber + 1, $listSeen, $runSeen));
        }

        $nextListIndex = $listIndex + 1;

        if (! isset($this->listSlugs[$nextListIndex])) {
            return null;
        }

        return $cursor->advancedTo($this->encodeCursor($nextListIndex, 1, [], $runSeen));
    }

    /**
     * @return array{0: int, 1: int, 2: list<string>, 3: list<string>}
     */
    private function decodeCursor(?string $position): array
    {
        if ($position === null || trim($position) === '') {
            return [0, 1, [], []];
        }

        $decoded = json_decode($position, true);

        if (! is_array($decoded)) {
            return [0, 1, [], []];
        }

        $listIndex = is_int($decoded['list_index'] ?? null) ? max(0, $decoded['list_index']) : 0;
        $page = is_int($decoded['page'] ?? null) ? max(1, $decoded['page']) : 1;
        $listSeen = is_array($decoded['list_seen'] ?? null)
            ? array_values(array_filter($decoded['list_seen'], is_string(...)))
            : [];
        $runSeen = is_array($decoded['run_seen'] ?? null)
            ? array_values(array_filter($decoded['run_seen'], is_string(...)))
            : [];

        return [$listIndex, $page, $listSeen, $runSeen];
    }

    /**
     * @param  list<string>  $listSeen
     * @param  list<string>  $runSeen
     */
    private function encodeCursor(int $listIndex, int $page, array $listSeen, array $runSeen): string
    {
        $payload = [
            'list_index' => $listIndex,
            'page' => $page,
            'list_seen' => array_slice($listSeen, -self::MAX_SEEN_IN_CURSOR),
            'run_seen' => array_slice($runSeen, -self::MAX_SEEN_IN_CURSOR),
        ];

        return json_encode($payload, JSON_THROW_ON_ERROR);
    }
}
