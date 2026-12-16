<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Domain\Failure\ParseChanged;

/**
 * Parses Pracuj.pl `__NEXT_DATA__` `groupedOffers` into structured
 * `ParsedOfferRow` items without ever reading description fields.
 */
final class GroupedOffersParser
{
    private const SOURCE_CODE = 'pracuj_pl';

    /**
     * @param  array<string, mixed>  $pageProps
     *
     * @throws ParseChanged
     */
    public function parse(array $pageProps, int $currentPage = 1, int $pagesPerKeyword = 2, ?string $keyword = null): ParsedOfferList
    {
        $container = $this->locateOffersContainer($pageProps);

        if (! array_key_exists('groupedOffers', $container) || ! is_array($container['groupedOffers']) || ! array_is_list($container['groupedOffers'])) {
            throw new ParseChanged(
                'The Pracuj.pl groupedOffers array is missing or malformed.',
                self::SOURCE_CODE,
                'missing_grouped_offers',
            );
        }

        $pagination = is_array($container['pagination'] ?? null) ? $container['pagination'] : [];
        $maxPages = is_int($pagination['maxPages'] ?? null) && $pagination['maxPages'] > 0
            ? $pagination['maxPages']
            : (is_int($container['maxPages'] ?? null) && $container['maxPages'] > 0 ? $container['maxPages'] : 1);

        $totalCount = is_int($container['groupedOffersTotalCount'] ?? null) && $container['groupedOffersTotalCount'] >= 0
            ? $container['groupedOffersTotalCount']
            : count($container['groupedOffers']);

        $hasNextPage = $currentPage < $maxPages;
        $truncated = $maxPages > $pagesPerKeyword;
        $rows = [];

        foreach ($container['groupedOffers'] as $index => $raw) {
            if (! is_array($raw)) {
                throw new ParseChanged(
                    'A Pracuj.pl entry inside groupedOffers has an unexpected shape.',
                    self::SOURCE_CODE,
                    'invalid_offer_entry',
                );
            }

            /** @var array<string, mixed> $raw */
            $rows[] = $this->mapRow($raw, $index, $truncated, $keyword);
        }

        return new ParsedOfferList($rows, $totalCount, $maxPages, $hasNextPage, $truncated);
    }

    /**
     * @param  array<string, mixed>  $pageProps
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function locateOffersContainer(array $pageProps): array
    {
        $queries = $pageProps['dehydratedState']['queries'] ?? null;

        if (is_array($queries)) {
            foreach ($queries as $query) {
                if (! is_array($query)) {
                    continue;
                }

                $data = $query['state']['data'] ?? null;

                if (is_array($data) && array_key_exists('groupedOffers', $data)) {
                    /** @var array<string, mixed> $data */
                    return $data;
                }
            }
        }

        $jobOffers = $pageProps['data']['jobOffers'] ?? null;

        if (is_array($jobOffers) && array_key_exists('groupedOffers', $jobOffers)) {
            /** @var array<string, mixed> $jobOffers */
            return $jobOffers;
        }

        if (array_key_exists('groupedOffers', $pageProps)) {
            return $pageProps;
        }

        throw new ParseChanged(
            'The Pracuj.pl __NEXT_DATA__ payload has no groupedOffers container.',
            self::SOURCE_CODE,
            'missing_grouped_offers',
        );
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function mapRow(array $raw, int $index, bool $truncated, ?string $keyword): ParsedOfferRow
    {
        $groupId = is_scalar($raw['groupId'] ?? null) ? trim((string) $raw['groupId']) : '';
        $offers = is_array($raw['offers'] ?? null) && array_is_list($raw['offers']) ? $raw['offers'] : [];
        $firstOffer = is_array($offers[0] ?? null) ? $offers[0] : [];

        $canonicalUrl = is_string($firstOffer['offerAbsoluteUri'] ?? null)
            ? trim($firstOffer['offerAbsoluteUri'])
            : '';

        $externalId = $this->resolveExternalId($firstOffer, $canonicalUrl, $groupId, $index);

        $workplaces = [];
        $seenWorkplaces = [];

        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $workplace = is_string($offer['displayWorkplace'] ?? null) ? trim($offer['displayWorkplace']) : '';

            if ($workplace !== '' && ! isset($seenWorkplaces[$workplace])) {
                $seenWorkplaces[$workplace] = true;
                $workplaces[] = $workplace;
            }
        }

        return new ParsedOfferRow(
            externalId: $externalId,
            groupId: $groupId !== '' ? $groupId : $externalId,
            canonicalUrl: $canonicalUrl,
            jobTitle: is_string($raw['jobTitle'] ?? null) ? trim($raw['jobTitle']) : '',
            companyName: is_string($raw['companyName'] ?? null) ? trim($raw['companyName']) : '',
            workplaces: $workplaces,
            workModes: $this->stringList($raw['workModes'] ?? []),
            positionLevels: $this->stringList($raw['positionLevels'] ?? []),
            contractTypes: $this->stringList($raw['typesOfContract'] ?? []),
            salaryDisplayText: is_string($raw['salaryDisplayText'] ?? null) && trim($raw['salaryDisplayText']) !== ''
                ? trim($raw['salaryDisplayText'])
                : null,
            technologies: $this->extractTechnologies($raw['technologies'] ?? []),
            publishedAt: is_string($raw['lastPublicated'] ?? null) && trim($raw['lastPublicated']) !== ''
                ? trim($raw['lastPublicated'])
                : null,
            expiresAt: is_string($raw['expirationDate'] ?? null) && trim($raw['expirationDate']) !== ''
                ? trim($raw['expirationDate'])
                : null,
            keyword: $keyword,
            listTruncated: $truncated,
        );
    }

    /**
     * @param  array<array-key, mixed>  $firstOffer
     */
    private function resolveExternalId(array $firstOffer, string $canonicalUrl, string $groupId, int $index): string
    {
        $partitionId = $firstOffer['partitionId'] ?? null;

        if (is_int($partitionId) && $partitionId > 0) {
            return (string) $partitionId;
        }

        if (is_string($partitionId) && trim($partitionId) !== '') {
            return trim($partitionId);
        }

        if ($canonicalUrl !== '' && preg_match('/,oferta,(\d+)/', $canonicalUrl, $matches) === 1) {
            return $matches[1];
        }

        if ($groupId !== '') {
            return $groupId;
        }

        return 'invalid-id-'.$index;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $values = [];

        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $values[] = trim($item);
            }
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    private function extractTechnologies(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $values = [];

        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $values[] = trim($item);

                continue;
            }

            if (is_array($item) && is_string($item['name'] ?? null) && trim($item['name']) !== '') {
                $values[] = trim($item['name']);
            }
        }

        return $values;
    }
}
