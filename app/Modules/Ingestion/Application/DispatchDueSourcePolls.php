<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\PollDispatcher;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;

/**
 * The scheduler's decision (docs/04, section 4.1): one `PollSource` request
 * per enabled source whose policy allows network access, which has an adapter
 * and whose next due time has passed. Disabled, unapproved and expired
 * sources are never dispatched. Only the clock and the database decide, so
 * the result is the same for the same state.
 */
final readonly class DispatchDueSourcePolls
{
    public function __construct(
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
        private IngestionRunRepository $runs,
        private PollSchedule $schedule,
        private PollDispatcher $dispatcher,
        private Clock $clock,
    ) {}

    /**
     * @return list<string> Codes of the sources a poll was dispatched for.
     */
    public function __invoke(CorrelationId $correlationId): array
    {
        $now = $this->clock->now();
        $slot = RunSlot::scheduled($now);
        $dispatched = [];

        foreach ($this->sources->enabledSourceCodes() as $code) {
            $policy = ($this->effectivePolicy)($code);
            $identity = $this->sources->identityOf($code);

            if ($policy === null || $identity === null || $this->gate->evaluateSource($policy)->isDenied() || ! $this->adapters->has($code)) {
                continue;
            }

            $lastRunAt = $this->runs->latestCreatedAt($identity->id);

            if (! $this->schedule->isDue($code, $lastRunAt, $now->toDateTimeImmutable())) {
                continue;
            }

            $this->dispatcher->dispatch(new PollRequest($code, $slot, $correlationId));
            $dispatched[] = $code;
        }

        return $dispatched;
    }
}
