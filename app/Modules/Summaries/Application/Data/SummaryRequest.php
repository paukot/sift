<?php

namespace App\Modules\Summaries\Application\Data;

use App\Modules\Summaries\Domain\InputSegment;
use InvalidArgumentException;

/**
 * Compact input for one summary: labeled lines of untrusted listing data that
 * the caller has already reduced to permitted fields. It is never logged or
 * stored.
 */
final readonly class SummaryRequest
{
    public const MAX_TEXT_LENGTH = 8000;

    /**
     * @param  list<InputSegment>  $segments
     */
    public function __construct(
        public array $segments,
        public string $language = 'en',
        public int $schemaVersion = 1,
        public int $sourcePolicyVersion = 1,
    ) {
        if ($segments === []) {
            throw new InvalidArgumentException('A summary request needs input text.');
        }

        if (mb_strlen($this->text()) > self::MAX_TEXT_LENGTH) {
            throw new InvalidArgumentException('A summary request is limited to '.self::MAX_TEXT_LENGTH.' characters.');
        }

        if (preg_match('/^[a-z]{2}$/', $language) !== 1 || $schemaVersion < 1 || $sourcePolicyVersion < 1) {
            throw new InvalidArgumentException('A summary request needs a two-letter language and positive versions.');
        }
    }

    public function text(): string
    {
        return implode("\n", array_map(static fn (InputSegment $segment): string => $segment->line(), $this->segments));
    }

    /**
     * @return list<string>
     */
    public function evidenceIds(): array
    {
        return array_map(static fn (InputSegment $segment): string => $segment->id, $this->segments);
    }

    /**
     * Cache identity of the input (docs/07, section 3): the same lines, language
     * and schema always give the same hash, whatever the spacing.
     */
    public function inputHash(): string
    {
        $normalized = implode("\n", array_map(
            static fn (InputSegment $segment): string => trim((string) preg_replace('/\s+/u', ' ', $segment->line())),
            $this->segments,
        ));

        return hash('sha256', $this->schemaVersion."\n".$this->language."\n".$normalized);
    }
}
