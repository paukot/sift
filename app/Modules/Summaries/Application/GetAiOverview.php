<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Application\Contracts\AiUsageLedger;
use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\Data\AiOverview;
use App\Modules\Summaries\Domain\AiBudget;
use App\Shared\Clock\Clock;

/**
 * AI health without reading server logs (docs/12, section 10): the switch, the
 * provider, today's budget, which sources may be processed and why not, and the
 * state of the work items.
 */
final readonly class GetAiOverview
{
    public function __construct(
        private AiSettingsRepository $settings,
        private SummaryProviderProfile $provider,
        private AiBudget $budget,
        private AiUsageLedger $ledger,
        private SummaryAvailability $availability,
        private SummaryRepository $summaries,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId): AiOverview
    {
        $sources = [];

        foreach ($this->availability->sourcesById() as $source) {
            $sources[] = ['code' => $source->code, 'name' => $source->name, 'refusal' => $this->availability->refusal($source->policy)];
        }

        return new AiOverview(
            enabled: $this->settings->isEnabled($userId),
            provider: $this->provider->current(),
            budget: $this->budget,
            usedToday: $this->ledger->usageOn($this->clock->now()->toDateTimeImmutable()),
            sources: $sources,
            jobCounts: $this->summaries->counts(),
        );
    }
}
