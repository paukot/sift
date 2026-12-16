<?php

namespace App\Modules\Summaries\Infrastructure\Persistence;

use App\Modules\Summaries\Application\Contracts\AiUsageLedger;
use App\Modules\Summaries\Domain\AiBudget;
use App\Modules\Summaries\Domain\AiUsage;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * One row per UTC day. The row is locked while the budget is checked and
 * booked.
 */
final class DatabaseAiUsageLedger implements AiUsageLedger
{
    public function reserve(DateTimeImmutable $at, AiBudget $budget, int $estimatedInputTokens, int $estimatedCostMicroUsd): bool
    {
        $day = $this->day($at);

        return DB::transaction(function () use ($day, $budget, $estimatedInputTokens, $estimatedCostMicroUsd): bool {
            DB::table('ai_usage_days')->insertOrIgnore(['day' => $day]);
            $row = DB::table('ai_usage_days')->where('day', $day)->lockForUpdate()->first();

            if (! $budget->allows($this->toUsage($row), $estimatedInputTokens, $estimatedCostMicroUsd)) {
                return false;
            }

            DB::table('ai_usage_days')->where('day', $day)->incrementEach([
                'requests' => 1,
                'input_tokens' => $estimatedInputTokens,
                'cost_micro_usd' => $estimatedCostMicroUsd,
            ]);

            return true;
        });
    }

    public function settle(DateTimeImmutable $at, int $inputTokenDelta, int $outputTokens, int $costDeltaMicroUsd): void
    {
        DB::update(
            'UPDATE ai_usage_days SET input_tokens = GREATEST(input_tokens + ?, 0), output_tokens = output_tokens + ?, cost_micro_usd = GREATEST(cost_micro_usd + ?, 0) WHERE day = ?',
            [$inputTokenDelta, $outputTokens, $costDeltaMicroUsd, $this->day($at)],
        );
    }

    public function usageOn(DateTimeImmutable $day): AiUsage
    {
        return $this->toUsage(DB::table('ai_usage_days')->where('day', $this->day($day))->first());
    }

    private function day(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
    }

    private function toUsage(?object $row): AiUsage
    {
        return $row instanceof stdClass
            ? new AiUsage((int) $row->requests, (int) $row->input_tokens, (int) $row->output_tokens, (int) $row->cost_micro_usd)
            : new AiUsage;
    }
}
