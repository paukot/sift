<?php

namespace App\Modules\Summaries\Application\Contracts;

use App\Modules\Summaries\Domain\AiBudget;
use App\Modules\Summaries\Domain\AiUsage;
use DateTimeImmutable;

/**
 * Daily usage, counted per UTC day.
 */
interface AiUsageLedger
{
    /**
     * Atomically books one request and its estimate when it fits the budget, so
     * concurrent workers cannot both take the last slot.
     */
    public function reserve(DateTimeImmutable $at, AiBudget $budget, int $estimatedInputTokens, int $estimatedCostMicroUsd): bool;

    /**
     * Replaces a reservation's estimate with what the provider reported.
     */
    public function settle(DateTimeImmutable $at, int $inputTokenDelta, int $outputTokens, int $costDeltaMicroUsd): void;

    public function usageOn(DateTimeImmutable $day): AiUsage;
}
