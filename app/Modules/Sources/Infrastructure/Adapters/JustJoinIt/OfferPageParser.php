<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Normalizer;

/**
 * Extracts structured facts from a Just Join IT public offer page using its
 * `<script type="application/ld+json">` JobPosting block, structural header/chip
 * DOM around `<h1>`, and stable `data-testid` skill and language attributes.
 * Never depends on hashed CSS class names and never retains description prose.
 */
final class OfferPageParser
{
    private const SOURCE_CODE = 'just_join_it';

    /**
     * @throws ParseChanged
     */
    public function parse(string $html): ParsedOfferPage
    {
        if (trim($html) === '') {
            throw new ParseChanged('The offer page HTML is empty.', self::SOURCE_CODE, 'empty_html');
        }

        $document = $this->loadHtml($html);
        $xpath = new DOMXPath($document);

        $jobPosting = $this->extractJobPosting($xpath);
        $h1 = $this->firstElement($xpath, '//h1');

        if (! $h1 instanceof DOMElement) {
            throw new ParseChanged('The offer page has no <h1> title heading.', self::SOURCE_CODE, 'missing_h1');
        }

        $title = $this->nonEmptyString($jobPosting['title'] ?? null) ?? $this->nodeText($h1);

        if ($title === null) {
            throw new ParseChanged('The offer page has no listing title.', self::SOURCE_CODE, 'missing_title');
        }

        [$categoryLabel, $headerLocation, $headerCompany, $chips, $visibleSalaries] = $this->extractHeaderMetadata($xpath, $h1);

        $hiringOrg = is_array($jobPosting['hiringOrganization'] ?? null) ? $jobPosting['hiringOrganization'] : [];
        $companyName = $this->nonEmptyString($hiringOrg['name'] ?? null) ?? $headerCompany;

        if ($companyName === null) {
            throw new ParseChanged('The offer page has no hiring organization name.', self::SOURCE_CODE, 'missing_hiring_organization');
        }

        $locationTexts = $this->resolveLocations($headerLocation, $jobPosting);
        $workingTime = $chips[0] ?? null;
        $contractChip = $chips[1] ?? null;
        $seniorityLabel = $chips[2] ?? null;
        $workModeLabel = $chips[3] ?? null;
        $contractLabels = $contractChip === null ? [] : $this->splitContractLabels($contractChip);

        return new ParsedOfferPage(
            title: $title,
            companyName: $companyName,
            categoryLabel: $categoryLabel,
            locationTexts: $locationTexts,
            workingTime: $workingTime,
            contractLabels: $contractLabels,
            seniorityLabel: $seniorityLabel,
            workModeLabel: $workModeLabel,
            jobLocationType: $this->nonEmptyString($jobPosting['jobLocationType'] ?? null),
            employmentTypes: $this->stringList($jobPosting['employmentType'] ?? null),
            visibleSalaries: $visibleSalaries,
            jsonLdSalaries: $this->extractJsonLdSalaries($jobPosting),
            requiredSkills: $this->extractSkills($xpath, 'offer-details-required-skill'),
            optionalSkills: $this->extractOptionalSkills($xpath),
            languages: $this->extractLanguages($xpath),
            datePosted: $this->nonEmptyString($jobPosting['datePosted'] ?? null),
            validThrough: $this->nonEmptyString($jobPosting['validThrough'] ?? null),
            descriptionHash: $this->hashDescription($jobPosting['description'] ?? null),
        );
    }

    private function loadHtml(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded) {
                throw new ParseChanged('The offer page HTML could not be parsed.', self::SOURCE_CODE, 'invalid_html');
            }

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function extractJobPosting(DOMXPath $xpath): array
    {
        $scripts = $xpath->query("//script[translate(@type, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')='application/ld+json']");

        if ($scripts === false || $scripts->length === 0) {
            throw new ParseChanged('The offer page has no JobPosting JSON-LD block.', self::SOURCE_CODE, 'missing_json_ld');
        }

        foreach ($scripts as $script) {
            if (! $script instanceof DOMElement) {
                continue;
            }

            $raw = trim($script->textContent);

            if ($raw === '') {
                continue;
            }

            $decoded = json_decode($raw, true);

            if (! is_array($decoded)) {
                continue;
            }

            $posting = $this->findJobPostingInJsonLd($decoded);

            if ($posting !== null) {
                return $posting;
            }
        }

        throw new ParseChanged('No JobPosting object was found in JSON-LD.', self::SOURCE_CODE, 'missing_json_ld');
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @return array<string, mixed>|null
     */
    private function findJobPostingInJsonLd(array $node): ?array
    {
        if ($this->hasJobPostingType($node['@type'] ?? null)) {
            /** @var array<string, mixed> $node */
            return $node;
        }

        if (isset($node['@graph']) && is_array($node['@graph'])) {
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

    /**
     * Traverse structurally around `<h1>` (without hashed CSS class selectors):
     * - `$titleBlock` = parent `<div>` of `<h1>`, containing sibling `<div>` category chip.
     * - `$headerRow` = parent of `$titleBlock`, containing sibling meta-info `<div>` (location `<div>` + `<h2>` company).
     * - `$heroCard` = parent of `$headerRow`, whose following `<div>` siblings hold the 4 positional chips and optional salary cards.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: list<string>, 4: list<array{amount: string, subtitle: string}>}
     */
    private function extractHeaderMetadata(DOMXPath $xpath, DOMElement $h1): array
    {
        $titleBlock = $h1->parentNode instanceof DOMElement ? $h1->parentNode : null;

        if (! $titleBlock instanceof DOMElement) {
            return [null, null, null, [], []];
        }

        $categoryLabel = null;

        foreach ($this->directChildElements($titleBlock, 'div') as $child) {
            $text = $this->nodeText($child);

            if ($text !== null) {
                $categoryLabel = $text;

                break;
            }
        }

        $headerRow = $titleBlock->parentNode instanceof DOMElement ? $titleBlock->parentNode : null;

        if (! $headerRow instanceof DOMElement) {
            return [$categoryLabel, null, null, [], []];
        }

        $headerLocation = null;
        $headerCompany = null;
        $metaBlock = null;

        foreach ($this->directChildElements($headerRow, 'div') as $child) {
            if (! $child->isSameNode($titleBlock)) {
                $metaBlock = $child;

                break;
            }
        }

        if ($metaBlock instanceof DOMElement) {
            $firstDiv = $this->directChildElements($metaBlock, 'div')[0] ?? null;

            if ($firstDiv instanceof DOMElement) {
                $headerLocation = $this->formatLocationText($firstDiv->textContent);
            }

            $h2 = $this->firstElement($xpath, './/h2', $metaBlock);

            if ($h2 instanceof DOMElement) {
                $headerCompany = $this->nodeText($h2);
            }
        }

        $heroCard = $headerRow->parentNode instanceof DOMElement ? $headerRow->parentNode : null;

        if (! $heroCard instanceof DOMElement) {
            return [$categoryLabel, $headerLocation, $headerCompany, [], []];
        }

        $heroChildren = $this->directChildElements($heroCard, 'div');
        $headerIndex = null;

        foreach ($heroChildren as $index => $child) {
            if ($child->isSameNode($headerRow)) {
                $headerIndex = $index;

                break;
            }
        }

        if ($headerIndex === null) {
            return [$categoryLabel, $headerLocation, $headerCompany, [], []];
        }

        $chips = [];
        $chipsContainer = $heroChildren[$headerIndex + 1] ?? null;

        if ($chipsContainer instanceof DOMElement) {
            foreach ($this->directChildElements($chipsContainer, 'div') as $chip) {
                $chipText = $this->nodeText($chip);

                if ($chipText !== null) {
                    $chips[] = $chipText;
                }
            }
        }

        $visibleSalaries = [];
        $salaryContainer = $heroChildren[$headerIndex + 2] ?? null;

        if ($salaryContainer instanceof DOMElement) {
            $cards = $xpath->query('.//div[count(./span) >= 2]', $salaryContainer);

            if ($cards !== false) {
                foreach ($cards as $card) {
                    if (! $card instanceof DOMElement) {
                        continue;
                    }

                    $spans = $this->directChildElements($card, 'span');

                    if (count($spans) < 2) {
                        continue;
                    }

                    $amount = $this->normalizeText($spans[0]->textContent);
                    $subtitle = $this->normalizeText($spans[1]->textContent);

                    if ($amount !== null && $subtitle !== null) {
                        $visibleSalaries[] = [
                            'amount' => $amount,
                            'subtitle' => $subtitle,
                        ];
                    }
                }
            }
        }

        return [$categoryLabel, $headerLocation, $headerCompany, $chips, $visibleSalaries];
    }

    /**
     * @param  array<string, mixed>  $jobPosting
     * @return list<string>
     */
    private function resolveLocations(?string $headerLocation, array $jobPosting): array
    {
        $locations = [];

        if ($headerLocation !== null) {
            $locations[] = $headerLocation;

            return $locations;
        }

        $jobLocation = $jobPosting['jobLocation'] ?? null;

        if (! is_array($jobLocation)) {
            return [];
        }

        $places = array_is_list($jobLocation) ? $jobLocation : [$jobLocation];

        foreach ($places as $place) {
            if (! is_array($place)) {
                continue;
            }

            $address = $place['address'] ?? null;

            if (! is_array($address)) {
                continue;
            }

            $locality = $this->nonEmptyString($address['addressLocality'] ?? null);

            if ($locality !== null && ! in_array($locality, $locations, true)) {
                $locations[] = $locality;
            }
        }

        return $locations;
    }

    /**
     * @param  array<string, mixed>  $jobPosting
     * @return list<array<string, mixed>>
     */
    private function extractJsonLdSalaries(array $jobPosting): array
    {
        $baseSalary = $jobPosting['baseSalary'] ?? null;

        if ($baseSalary === null) {
            return [];
        }

        if (! is_array($baseSalary)) {
            return [['invalid' => true]];
        }

        if (array_is_list($baseSalary)) {
            $list = [];

            foreach ($baseSalary as $item) {
                $list[] = is_array($item) ? $item : ['invalid' => true];
            }

            return $list;
        }

        /** @var array<string, mixed> $baseSalary */
        return [$baseSalary];
    }

    /**
     * @return list<array{name: string, level: ?string}>
     */
    private function extractOptionalSkills(DOMXPath $xpath): array
    {
        return $this->extractSkillsFromNodes(
            $xpath->query("//li[@data-testid='offer-details-nice-to-have-skill' or @data-testid='offer-details-optional-skill']"),
            $xpath,
        );
    }

    /**
     * @return list<array{name: string, level: ?string}>
     */
    private function extractSkills(DOMXPath $xpath, string $testId): array
    {
        return $this->extractSkillsFromNodes(
            $xpath->query("//li[@data-testid='{$testId}']"),
            $xpath,
        );
    }

    /**
     * @return list<array{name: string, level: ?string}>
     */
    private function extractSkillsFromNodes(mixed $nodes, DOMXPath $xpath): array
    {
        if (! $nodes instanceof \DOMNodeList) {
            return [];
        }

        $skills = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $h4 = $this->firstElement($xpath, './/h4', $node);
            $name = null;

            if ($h4 instanceof DOMElement) {
                $name = $this->normalizeText($h4->getAttribute('title')) ?? $this->nodeText($h4);
            }

            if ($name === null) {
                continue;
            }

            $levelEl = $this->firstElement($xpath, ".//*[@data-testid='offer-details-skill-level']", $node);
            $level = $levelEl instanceof DOMElement ? $this->nodeText($levelEl) : null;

            $skills[] = [
                'name' => $name,
                'level' => $level,
            ];
        }

        return $skills;
    }

    /**
     * @return list<array{name: string, level: ?string}>
     */
    private function extractLanguages(DOMXPath $xpath): array
    {
        $nodes = $xpath->query("//*[@data-testid='offer-details-language-chip']");

        if ($nodes === false) {
            return [];
        }

        $languages = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $levelEl = $this->firstElement($xpath, ".//*[@data-testid='offer-details-language-level']", $node);
            $level = $levelEl instanceof DOMElement ? $this->nodeText($levelEl) : null;
            $name = null;

            foreach ($this->directChildElements($node, 'span') as $span) {
                if ($levelEl instanceof DOMElement && $span->isSameNode($levelEl)) {
                    continue;
                }

                $candidate = $this->nodeText($span);

                if ($candidate !== null) {
                    $name = $candidate;

                    break;
                }
            }

            if ($name === null) {
                continue;
            }

            $languages[] = [
                'name' => $name,
                'level' => $level,
            ];
        }

        return $languages;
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

    /**
     * @return list<string>
     */
    private function splitContractLabels(string $contractChip): array
    {
        $parts = preg_split('/\s*[,\/]\s*/u', $contractChip) ?: [];
        $labels = [];

        foreach ($parts as $part) {
            $clean = $this->normalizeText($part);

            if ($clean !== null && ! in_array($clean, $labels, true)) {
                $labels[] = $clean;
            }
        }

        return $labels;
    }

    private function formatLocationText(string $raw): ?string
    {
        $text = $this->normalizeText($raw);

        if ($text === null) {
            return null;
        }

        return (string) preg_replace('/\s*,\s*/u', ', ', $text);
    }

    /**
     * @return list<DOMElement>
     */
    private function directChildElements(DOMElement $parent, string $tagName): array
    {
        $elements = [];

        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === $tagName) {
                $elements[] = $child;
            }
        }

        return $elements;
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

    private function nodeText(DOMNode $node): ?string
    {
        return $this->normalizeText($node->textContent);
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

                if ($clean !== null) {
                    $items[] = $clean;
                }
            }
        }

        return $items;
    }
}
