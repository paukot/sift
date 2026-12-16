<?php

namespace App\Modules\Summaries\Domain;

/**
 * What one UTC day has used so far.
 */
final readonly class AiUsage
{
    public function __construct(
        public int $requests = 0,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $costMicroUsd = 0,
    ) {}
}
