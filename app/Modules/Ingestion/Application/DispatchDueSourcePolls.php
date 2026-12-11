<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\PollDispatcher;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\SourceHealth;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use DateTimeImmutable;

/**
 * The scheduler's decision (docs/04, section 4.1): one `PollSource` request
 * per enabled source whose policy allows network access, which has an adapter
 * and whose next due time has passed. Disabled, unapproved and expired
 * sources are never dispatched. Two more states hold a source back until the
 * owner acts or the hint expires, so a source that just refused access is not
 * asked again (docs/04, section 9; docs/09, section 5):
 *
 * - its latest finished run was blocked, or its health is an incident: only a
 *   manual run, which ends the block when it succeeds, resumes the schedule;
 * - its latest run carries a not-before time from a Retry-After hint that has
 *   not passed yet.
 *
 * Only the clock and the database decide, so the result is the same for the
 * same state.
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

            if ($this->isHeldBack($code, $identity->id, $now->toDateTimeImmutable())) {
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

    private function isHeldBack(string $sourceCode, string $sourceId, DateTimeImmutable $now): bool
    {
        if ($this->runs->latestFinishedStatus($sourceId) === IngestionRunStatus::Blocked || $this->sources->healthOf($sourceCode) === SourceHealth::Incident) {
            return true;
        }

        $notBefore = $this->runs->retryNotBefore($sourceId);

        return $notBefore !== null && $notBefore > $now;
    }
}
