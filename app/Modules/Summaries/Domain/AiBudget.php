<?php

namespace App\Modules\Summaries\Domain;

/**
 * The daily limits and prices of docs/07, section 5. Money is integer
 * micro-US-dollars. A price of zero means the price has not been configured, so
 * only the request and token limits can stop spending.
 */
final readonly class AiBudget
{
    public function __construct(
        public int $requestsPerDay,
        public int $inputTokensPerDay,
        public int $costMicroUsdPerDay,
        public int $inputPriceMicroUsdPerMillion,
        public int $outputPriceMicroUsdPerMillion,
    ) {}

    /**
     * Rounded up, so many small calls cannot add up to a free overrun.
     */
    public function cost(int $inputTokens, int $outputTokens): int
    {
        return intdiv(
            $inputTokens * $this->inputPriceMicroUsdPerMillion + $outputTokens * $this->outputPriceMicroUsdPerMillion + 999_999,
            1_000_000,
        );
    }

    /**
     * Whether one more request of the estimated size fits in today's usage.
     */
    public function allows(AiUsage $usedToday, int $estimatedInputTokens, int $estimatedCostMicroUsd): bool
    {
        return $usedToday->requests < $this->requestsPerDay
            && $usedToday->inputTokens + $estimatedInputTokens <= $this->inputTokensPerDay
            && $usedToday->costMicroUsd + $estimatedCostMicroUsd <= $this->costMicroUsdPerDay;
    }
}
