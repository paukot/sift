<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Parses server-rendered No Fluff Jobs list pages purely from visible card DOM
 * markup (`nfj-postings-list` sections before "Mogą Cię też zainteresować" and
 * `a[nfj-postings-item]` elements with `data-cy` attributes). Never reads the
 * embedded `serverApp-state` transfer JSON.
 */
final class ListPageParser
{
    private const SOURCE_CODE = 'no_fluff_jobs';

    private const BASE_URL = 'https://nofluffjobs.com';

    /**
     * @return list<ParsedCard>
     *
     * @throws ParseChanged
     */
    public function parse(string $html, string $listSlug): array
    {
        if (trim($html) === '') {
            throw new ParseChanged('The No Fluff Jobs list page is empty.', self::SOURCE_CODE, 'empty_html');
        }

        $document = $this->loadHtml($html);
        $xpath = new DOMXPath($document);

        $containers = $xpath->query('//nfj-postings-list | //nfj-search-results');

        if ($containers === false || $containers->length === 0) {
            throw new ParseChanged(
                'The No Fluff Jobs postings container is missing.',
                self::SOURCE_CODE,
                'missing_postings_container',
            );
        }

        // Document-order scan: stop cleanly when the recommendations heading appears
        // (whether placed before or inside the recommendations nfj-postings-list).
        $nodes = $xpath->query(
            "//h2[contains(normalize-space(.), 'Mogą Cię też zainteresować')] | //nfj-postings-list//a[@nfj-postings-item]",
        );

        if ($nodes === false) {
            return [];
        }

        $cards = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            if (strtolower($node->nodeName) === 'h2') {
                break;
            }

            $cards[] = $this->parseCard($xpath, $node, $listSlug);
        }

        return $cards;
    }

    private function loadHtml(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded) {
                throw new ParseChanged('The No Fluff Jobs HTML could not be parsed.', self::SOURCE_CODE, 'invalid_html');
            }

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @throws ParseChanged
     */
    private function parseCard(DOMXPath $xpath, DOMElement $card, string $listSlug): ParsedCard
    {
        $href = trim($card->getAttribute('href'));
        $slug = $this->extractSlug($href);

        if ($slug === null) {
            throw new ParseChanged(
                'A No Fluff Jobs card is missing its expected /pl/job/{slug} link.',
                self::SOURCE_CODE,
                'missing_card_href',
            );
        }

        $title = $this->firstText($xpath, ".//h3[@data-cy='title position on the job offer listing']", $card) ?? '';
        $contract = $this->firstText($xpath, ".//*[@data-cy='contract type on the job offer listing']", $card);
        $salaryText = $this->firstText($xpath, ".//*[@data-cy='salary ranges on the job offer listing']", $card);

        $categoryNodes = $xpath->query(".//*[@data-cy='category name on the job offer listing']", $card);
        $category = null;
        $technologies = [];

        if ($categoryNodes !== false) {
            foreach ($categoryNodes as $index => $catNode) {
                if (! $catNode instanceof DOMElement) {
                    continue;
                }

                $label = $this->normalizeText($catNode->textContent);

                if ($label === null) {
                    continue;
                }

                if ($index === 0) {
                    $category = $label;
                } else {
                    $technologies[] = $label;
                }
            }
        }

        $locationEl = $this->firstElement($xpath, ".//*[@data-cy='location on the job offer listing']", $card);
        $locationText = $locationEl instanceof DOMElement ? $this->normalizeText($locationEl->textContent) : null;
        $company = '';
        $workModeMarker = null;

        if ($locationEl instanceof DOMElement) {
            $locationWrapper = $locationEl->parentNode;

            if ($locationWrapper instanceof DOMElement) {
                $wrapperText = $this->normalizeText($locationWrapper->textContent) ?? '';

                if ($locationText !== null && mb_stripos($locationText, 'Zdalnie') !== false) {
                    $workModeMarker = 'Zdalnie';
                } elseif (mb_stripos($wrapperText, 'Hybrydowo') !== false) {
                    $workModeMarker = 'Hybrydowo';
                }

                $companyNode = $this->previousElementSibling($locationWrapper, 'span');

                if ($companyNode instanceof DOMElement) {
                    $company = $this->normalizeText($companyNode->textContent) ?? '';
                }
            }
        }

        $supText = $this->firstText($xpath, ".//*[@data-cy='sup']", $card);
        $isNew = $supText !== null && mb_stripos($supText, 'NOWA') !== false;

        return new ParsedCard(
            externalId: $slug,
            url: self::BASE_URL.'/pl/job/'.$slug,
            title: $title,
            company: $company,
            contract: $contract,
            salaryText: $salaryText,
            category: $category,
            technologies: $technologies,
            locationText: $locationText,
            workModeMarker: $workModeMarker,
            isNew: $isNew,
            listSlug: $listSlug,
        );
    }

    private function extractSlug(string $href): ?string
    {
        $path = parse_url($href, PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        if (preg_match('#^/pl/job/([^/?\#]+)$#', $path, $matches) !== 1) {
            return null;
        }

        $slug = trim($matches[1]);

        return $slug === '' ? null : $slug;
    }

    private function previousElementSibling(DOMElement $element, string $tagName): ?DOMElement
    {
        for ($sibling = $element->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
            if ($sibling instanceof DOMElement && strtolower($sibling->nodeName) === $tagName) {
                return $sibling;
            }
        }

        return null;
    }

    private function firstElement(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?DOMElement
    {
        $nodes = $xpath->query($query, $context);

        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $first = $nodes->item(0);

        return $first instanceof DOMElement ? $first : null;
    }

    private function firstText(DOMXPath $xpath, string $query, ?DOMNode $context = null): ?string
    {
        $element = $this->firstElement($xpath, $query, $context);

        return $element instanceof DOMElement ? $this->normalizeText($element->textContent) : null;
    }

    private function normalizeText(string $value): ?string
    {
        $clean = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $value));

        return $clean === '' ? null : $clean;
    }
}
