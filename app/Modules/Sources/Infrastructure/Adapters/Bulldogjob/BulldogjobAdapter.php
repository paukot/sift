<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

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
 * Inline adapter for Bulldogjob: fetches configured public skill list pages
 * (`/companies/jobs/s/skills,{Skill}`) and reads normalized fields strictly
 * from `__NEXT_DATA__` `props.pageProps.jobs`.
 */
final readonly class BulldogjobAdapter implements SourceAdapter
{
    public const SOURCE_CODE = 'bulldogjob';

    public const ADAPTER_VERSION = '1.0.0';

    public const PARSER_VERSION = '1.0.0';

    private const BASE_URL = 'https://bulldogjob.pl';

    private const MAX_SEEN_IN_CURSOR = 2000;

    /**
     * @param  list<string>  $skills
     */
    public function __construct(
        private SourceHttpClient $client,
        private NextDataExtractor $nextData,
        private JobListParser $parser,
        private BulldogjobCandidateMapper $mapper,
        private Clock $clock,
        private array $skills,
    ) {}

    public function capabilities(): SourceCapabilities
    {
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
            maxDiscoveryPagesPerRun: max(1, count($this->skills)),
        );
    }

    public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
    {
        if ($this->skills === []) {
            return new DiscoveryPage([], null);
        }

        [$skillIndex, $seen] = $this->decodeCursor($cursor->position);

        if (! isset($this->skills[$skillIndex])) {
            return new DiscoveryPage([], null);
        }

        $skill = $this->skills[$skillIndex];
        $url = self::BASE_URL.'/companies/jobs/s/skills,'.rawurlencode($skill);
        $response = $this->client->get($url);

        if (! $response->isSuccessful()) {
            throw new ParseChanged(
                'The Bulldogjob list page returned HTTP '.$response->status.'.',
                self::SOURCE_CODE,
                'list_http_'.$response->status,
            );
        }

        $pageProps = $this->nextData->extractPageProps($response->body);
        $parsedList = $this->parser->parse($pageProps, $skill);

        $seenMap = array_fill_keys($seen, true);
        $references = [];

        foreach ($parsedList->jobs as $row) {
            if (isset($seenMap[$row->externalId])) {
                continue;
            }

            $seenMap[$row->externalId] = true;
            $canonicalSlug = $row->fullId !== '' ? $row->fullId : $row->externalId;
            $canonicalUrl = self::BASE_URL.'/companies/jobs/'.$canonicalSlug;

            $references[] = new ListingReference(
                sourceCode: self::SOURCE_CODE,
                externalId: $row->externalId,
                url: $canonicalUrl,
                hints: $row->toHints(),
                inScope: true,
            );
        }

        $nextIndex = $skillIndex + 1;
        $nextCursor = isset($this->skills[$nextIndex])
            ? $cursor->advancedTo($this->encodeCursor($nextIndex, array_keys($seenMap)))
            : null;

        return new DiscoveryPage($references, $nextCursor);
    }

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

    /**
     * @return array{0: int, 1: list<string>}
     */
    private function decodeCursor(?string $position): array
    {
        if ($position === null || trim($position) === '') {
            return [0, []];
        }

        $decoded = json_decode($position, true);

        if (! is_array($decoded)) {
            return [0, []];
        }

        $index = is_int($decoded['index'] ?? null) ? max(0, $decoded['index']) : 0;
        $seen = is_array($decoded['seen'] ?? null)
            ? array_values(array_filter($decoded['seen'], is_string(...)))
            : [];

        return [$index, $seen];
    }

    /**
     * @param  list<string>  $seen
     */
    private function encodeCursor(int $index, array $seen): string
    {
        return json_encode([
            'index' => $index,
            'seen' => array_slice($seen, -self::MAX_SEEN_IN_CURSOR),
        ], JSON_THROW_ON_ERROR);
    }
}
