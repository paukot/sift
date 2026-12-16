<?php

namespace App\Modules\Summaries\Application\Data;

use App\Modules\Summaries\Domain\AiBudget;
use App\Modules\Summaries\Domain\AiUsage;

final readonly class AiOverview
{
    /**
     * @param  list<array{code: string, name: string, refusal: string|null}>  $sources
     * @param  array<string, int>  $jobCounts  by `status` or `status:error_code`
     */
    public function __construct(
        public bool $enabled,
        public ProviderProfile $provider,
        public AiBudget $budget,
        public AiUsage $usedToday,
        public array $sources,
        public array $jobCounts,
    ) {}
}
