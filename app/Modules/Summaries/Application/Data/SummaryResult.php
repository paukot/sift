<?php

namespace App\Modules\Summaries\Application\Data;

use InvalidArgumentException;

/**
 * Structured output of a summary provider, a reduced form of the schema in
 * docs/07, section 2. The application treats it as untrusted until validated.
 */
final readonly class SummaryResult
{
    public const CONFIDENCE_LEVELS = ['low', 'medium', 'high'];

    /**
     * @param  list<string>  $concernsOrAmbiguities
     */
    public function __construct(
        public string $provider,
        public string $model,
        public string $promptVersion,
        public int $schemaVersion,
        public string $language,
        public string $inputHash,
        public string $summary,
        public array $concernsOrAmbiguities,
        public string $confidence,
        public int $inputTokens,
        public int $outputTokens,
    ) {
        if ($provider === '' || $model === '' || $promptVersion === '' || trim($summary) === '') {
            throw new InvalidArgumentException('A summary result names its provider, model, prompt version and summary.');
        }

        if (preg_match('/^[0-9a-f]{64}$/', $inputHash) !== 1) {
            throw new InvalidArgumentException('A summary result carries the SHA-256 hash of its input.');
        }

        if (! in_array($confidence, self::CONFIDENCE_LEVELS, true) || $inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidArgumentException('A summary result has a known confidence and non-negative token counts.');
        }
    }
}
