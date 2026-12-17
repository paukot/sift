<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use DOMDocument;
use DOMElement;
use DOMXPath;
use JsonException;

/**
 * Extracts and validates `props.pageProps` from the single `<script id="__NEXT_DATA__"
 * type="application/json">` element of a Next.js board page (Bulldogjob,
 * Pracuj.pl). Never reads `__APOLLO_STATE__` or external endpoints. Failures
 * carry the board's source code and name, so reason codes stay per board.
 */
final readonly class NextDataExtractor
{
    private const MAX_JSON_BYTES = 4 * 1024 * 1024;

    private const MAX_JSON_DEPTH = 64;

    public function __construct(
        private string $sourceCode,
        private string $boardName,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    public function extractPageProps(string $html): array
    {
        if (trim($html) === '') {
            throw new ParseChanged('The '.$this->boardName.' page HTML is empty.', $this->sourceCode, 'empty_html');
        }

        $scriptJson = $this->findNextDataScript($html);

        if (strlen($scriptJson) > self::MAX_JSON_BYTES) {
            throw new ParseChanged('The __NEXT_DATA__ payload exceeds the parser size bound.', $this->sourceCode, 'next_data_too_large');
        }

        try {
            $decoded = json_decode($scriptJson, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ParseChanged(
                'The __NEXT_DATA__ script is not valid JSON.',
                $this->sourceCode,
                'invalid_next_data_json',
                $exception,
            );
        }

        if (! is_array($decoded) || ! is_array($decoded['props']['pageProps'] ?? null)) {
            throw new ParseChanged(
                'The __NEXT_DATA__ payload has no props.pageProps object.',
                $this->sourceCode,
                'missing_page_props',
            );
        }

        /** @var array<string, mixed> $pageProps */
        $pageProps = $decoded['props']['pageProps'];

        return $pageProps;
    }

    /**
     * @throws ParseChanged
     */
    private function findNextDataScript(string $html): string
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded) {
                throw new ParseChanged('The '.$this->boardName.' HTML could not be parsed.', $this->sourceCode, 'invalid_html');
            }

            $xpath = new DOMXPath($document);
            $nodes = $xpath->query("//script[@id='__NEXT_DATA__']");

            if ($nodes === false || $nodes->length === 0) {
                throw new ParseChanged('The page has no __NEXT_DATA__ script tag.', $this->sourceCode, 'missing_next_data');
            }

            $first = $nodes->item(0);

            if (! $first instanceof DOMElement || trim($first->textContent) === '') {
                throw new ParseChanged('The __NEXT_DATA__ script tag is empty.', $this->sourceCode, 'missing_next_data');
            }

            return trim($first->textContent);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
