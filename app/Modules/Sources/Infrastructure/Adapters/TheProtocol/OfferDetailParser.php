<?php

namespace App\Modules\Sources\Infrastructure\Adapters\TheProtocol;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use DOMDocument;
use DOMElement;
use DOMXPath;
use JsonException;
use Normalizer;

/**
 * Extracts structured facts from a the:protocol public offer page via its
 * required `<script type="application/ld+json">` JobPosting block and optional
 * `<script id="__NEXT_DATA__">` `props.pageProps.offer` block. Never retains
 * description prose (computes a normalized SHA-256 digest only).
 */
final class OfferDetailParser
{
    private const SOURCE_CODE = 'the_protocol';

    private const MAX_JSON_BYTES = 4 * 1024 * 1024;

    private const MAX_JSON_DEPTH = 64;

    /**
     * @throws ParseChanged
     */
    public function parse(string $html): ParsedOfferDetail
    {
        if (trim($html) === '') {
            throw new ParseChanged('The offer detail HTML is empty.', self::SOURCE_CODE, 'empty_html');
        }

        $document = $this->loadHtml($html);
        $xpath = new DOMXPath($document);

        $jobPosting = $this->extractJobPosting($xpath);
        $title = $this->nonEmptyString($jobPosting['title'] ?? null);

        if ($title === null) {
            throw new ParseChanged('The JobPosting block has no listing title.', self::SOURCE_CODE, 'missing_title');
        }

        $companyName = $this->extractCompanyName($jobPosting['hiringOrganization'] ?? null);

        if ($companyName === null) {
            throw new ParseChanged('The JobPosting block has no hiring organization name.', self::SOURCE_CODE, 'missing_hiring_organization');
        }

        $offer = $this->extractOptionalOffer($xpath);

        return new ParsedOfferDetail(
            title: $title,
            companyName: $companyName,
            datePosted: $this->nonEmptyString($jobPosting['datePosted'] ?? null),
            validThrough: $this->nonEmptyString($jobPosting['validThrough'] ?? null),
            employmentTypes: $this->stringList($jobPosting['employmentType'] ?? null),
            jsonLdLocations: $this->extractJsonLdLocations($jobPosting['jobLocation'] ?? null),
            jsonLdSalaries: $this->extractJsonLdSalaries($jobPosting['baseSalary'] ?? null),
            descriptionHash: $this->hashDescription($jobPosting['description'] ?? null),
            positionLevelIds: $offer !== null ? $this->extractPositionLevelIds($offer) : [],
            workModes: $offer !== null ? $this->extractWorkModes($offer) : [],
            contracts: $offer !== null ? $this->extractContracts($offer) : [],
            workplaces: $offer !== null ? $this->extractWorkplaces($offer) : [],
            expectedTechnologies: $offer !== null ? $this->extractTechnologies($offer, 'expected') : [],
            optionalTechnologies: $offer !== null ? $this->extractTechnologies($offer, 'optional') : [],
            hasNextData: $offer !== null,
        );
    }

    /**
     * @throws ParseChanged
     */
    private function loadHtml(string $html): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $loaded = $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);

            if ($loaded === false) {
                throw new ParseChanged('The offer page HTML could not be parsed.', self::SOURCE_CODE, 'invalid_html');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function extractJobPosting(DOMXPath $xpath): array
    {
        $scripts = $xpath->query("//script[translate(@type, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')='application/ld+json']");

        if ($scripts !== false) {
            foreach ($scripts as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                $raw = trim($node->textContent);

                if ($raw === '' || strlen($raw) > self::MAX_JSON_BYTES) {
                    continue;
                }

                try {
                    $decoded = json_decode($raw, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    continue;
                }

                if (! is_array($decoded)) {
                    continue;
                }

                $found = $this->findJobPostingInJsonLd($decoded);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        throw new ParseChanged('The offer page has no JobPosting JSON-LD block.', self::SOURCE_CODE, 'missing_job_posting');
    }

    /**
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    private function findJobPostingInJsonLd(array $node): ?array
    {
        if ($this->hasJobPostingType($node['@type'] ?? null)) {
            /** @var array<string, mixed> $node */
            return $node;
        }

        if (is_array($node['@graph'] ?? null)) {
            $found = $this->findJobPostingInJsonLd($node['@graph']);

            if ($found !== null) {
                return $found;
            }
        }

        if (array_is_list($node)) {
            foreach ($node as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $found = $this->findJobPostingInJsonLd($item);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function hasJobPostingType(mixed $type): bool
    {
        if (is_string($type)) {
            return $type === 'JobPosting';
        }

        if (is_array($type)) {
            return in_array('JobPosting', $type, true);
        }

        return false;
    }

    private function extractCompanyName(mixed $hiringOrganization): ?string
    {
        if (is_string($hiringOrganization)) {
            return $this->normalizeText($hiringOrganization);
        }

        if (is_array($hiringOrganization)) {
            return $this->nonEmptyString($hiringOrganization['name'] ?? null);
        }

        return null;
    }

    /**
     * @return list<array{city: ?string, country: ?string}>
     */
    private function extractJsonLdLocations(mixed $jobLocation): array
    {
        if (! is_array($jobLocation)) {
            return [];
        }

        $entries = array_is_list($jobLocation) ? $jobLocation : [$jobLocation];
        $locations = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $address = is_array($entry['address'] ?? null) ? $entry['address'] : $entry;
            $city = $this->nonEmptyString($address['addressLocality'] ?? null);
            $country = $this->nonEmptyString($address['addressCountry'] ?? null);

            if ($city === null && $country === null) {
                continue;
            }

            $locations[] = [
                'city' => $city,
                'country' => $country,
            ];
        }

        return $locations;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractJsonLdSalaries(mixed $baseSalary): array
    {
        if ($baseSalary === null) {
            return [];
        }

        if (! is_array($baseSalary)) {
            return [['invalid' => true]];
        }

        $entries = array_is_list($baseSalary) ? $baseSalary : [$baseSalary];
        $normalized = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                $normalized[] = ['invalid' => true];

                continue;
            }

            $normalized[] = [
                'currency' => $entry['currency'] ?? null,
                'value' => $entry['value'] ?? null,
            ];
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractOptionalOffer(DOMXPath $xpath): ?array
    {
        $nodes = $xpath->query("//script[@id='__NEXT_DATA__']");

        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $script = $nodes->item(0);

        if (! $script instanceof DOMElement) {
            return null;
        }

        $raw = trim($script->textContent);

        if ($raw === '' || strlen($raw) > self::MAX_JSON_BYTES) {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        $offer = is_array($decoded) ? ($decoded['props']['pageProps']['offer'] ?? null) : null;

        if (! is_array($offer)) {
            return null;
        }

        /** @var array<string, mixed> $offer */
        return $offer;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return list<string>
     */
    private function extractPositionLevelIds(array $offer): array
    {
        return $this->stringList($offer['attributes']['employment']['positionLevelIds'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return list<string>
     */
    private function extractWorkModes(array $offer): array
    {
        $raw = $offer['attributes']['employment']['detailedWorkModes'] ?? null;

        if (! is_array($raw)) {
            return [];
        }

        $modes = [];

        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $code = $this->nonEmptyString($entry['code'] ?? ($entry['name'] ?? null));

            if ($code !== null && ! in_array($code, $modes, true)) {
                $modes[] = $code;
            }
        }

        return $modes;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return list<array<string, mixed>>
     */
    private function extractContracts(array $offer): array
    {
        $raw = $offer['attributes']['employment']['typesOfContracts'] ?? null;

        if (! is_array($raw)) {
            return [];
        }

        $contracts = [];

        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $name = $this->nonEmptyString($entry['name'] ?? null);
            $salary = is_array($entry['salary'] ?? null) ? $entry['salary'] : null;

            if ($name === null && $salary === null) {
                continue;
            }

            $contracts[] = [
                'name' => $name,
                'salary' => $salary,
            ];
        }

        return $contracts;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return list<array{city: ?string, country: ?string}>
     */
    private function extractWorkplaces(array $offer): array
    {
        $raw = $offer['attributes']['workplaces'] ?? null;

        if (! is_array($raw)) {
            return [];
        }

        $locations = [];

        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $city = $this->nonEmptyString($entry['city'] ?? null);
            $country = $this->nonEmptyString($entry['country'] ?? null);

            if ($city === null && $country === null) {
                continue;
            }

            $locations[] = [
                'city' => $city,
                'country' => $country,
            ];
        }

        return $locations;
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return list<string>
     */
    private function extractTechnologies(array $offer, string $bucket): array
    {
        $raw = $offer['technologies'][$bucket] ?? null;

        if (! is_array($raw)) {
            return [];
        }

        $names = [];

        foreach ($raw as $entry) {
            if (is_string($entry)) {
                $clean = $this->normalizeText($entry);
            } elseif (is_array($entry)) {
                $clean = $this->nonEmptyString($entry['name'] ?? null);
            } else {
                $clean = null;
            }

            if ($clean !== null && ! in_array($clean, $names, true)) {
                $names[] = $clean;
            }
        }

        return $names;
    }

    private function hashDescription(mixed $description): ?string
    {
        if (! is_string($description) || trim($description) === '') {
            return null;
        }

        $plain = html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (class_exists(Normalizer::class)) {
            $plain = Normalizer::normalize($plain, Normalizer::FORM_C) ?: $plain;
        }

        $plain = (string) preg_replace('/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $plain);
        $plain = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $plain));

        return $plain === '' ? null : hash('sha256', $plain);
    }

    private function nonEmptyString(mixed $value): ?string
    {
        return is_string($value) ? $this->normalizeText($value) : null;
    }

    private function normalizeText(string $value): ?string
    {
        $clean = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $value));

        return $clean === '' ? null : $clean;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $clean = $this->normalizeText($value);

            return $clean === null ? [] : [$clean];
        }

        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_string($item)) {
                $clean = $this->normalizeText($item);

                if ($clean !== null && ! in_array($clean, $items, true)) {
                    $items[] = $clean;
                }
            }
        }

        return $items;
    }
}
