<?php

namespace App\Modules\Summaries\Application\Data;

use InvalidArgumentException;

/**
 * What a summary provider answered. `output` is the raw text of the answer and
 * is untrusted until SummaryOutputValidator accepts it.
 */
final readonly class SummaryResult
{
    public function __construct(
        public string $provider,
        public string $model,
        public string $promptVersion,
        public int $schemaVersion,
        public string $language,
        public string $inputHash,
        public string $output,
        public int $inputTokens,
        public int $outputTokens,
    ) {
        if ($provider === '' || $model === '' || $promptVersion === '') {
            throw new InvalidArgumentException('A summary result names its provider, model and prompt version.');
        }

        if (preg_match('/^[0-9a-f]{64}$/', $inputHash) !== 1) {
            throw new InvalidArgumentException('A summary result carries the SHA-256 hash of its input.');
        }

        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidArgumentException('A summary result has non-negative token counts.');
        }
    }
}
