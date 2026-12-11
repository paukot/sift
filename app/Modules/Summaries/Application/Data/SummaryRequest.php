<?php

namespace App\Modules\Summaries\Application\Data;

use InvalidArgumentException;

/**
 * Compact input for one summary. The text is untrusted listing data that the
 * caller has already reduced to permitted fields; it is never logged.
 */
final readonly class SummaryRequest
{
    public const MAX_TEXT_LENGTH = 8000;

    public function __construct(
        public string $text,
        public string $language = 'en',
        public int $schemaVersion = 1,
        public int $sourcePolicyVersion = 1,
    ) {
        if (trim($text) === '') {
            throw new InvalidArgumentException('A summary request needs input text.');
        }

        if (mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new InvalidArgumentException('A summary request is limited to '.self::MAX_TEXT_LENGTH.' characters.');
        }

        if (preg_match('/^[a-z]{2}$/', $language) !== 1 || $schemaVersion < 1 || $sourcePolicyVersion < 1) {
            throw new InvalidArgumentException('A summary request needs a two-letter language and positive versions.');
        }
    }

    /**
     * Cache identity of the input (docs/07, section 3): the same text, language
     * and schema always give the same hash, whatever the whitespace.
     */
    public function inputHash(): string
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $this->text));

        return hash('sha256', $this->schemaVersion."\n".$this->language."\n".$normalized);
    }
}
