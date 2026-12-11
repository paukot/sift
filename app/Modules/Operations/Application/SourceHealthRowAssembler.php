<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Operations\Application\Data\IngestionRunSummary;
use App\Modules\Operations\Application\Data\PollingWindowStatus;
use App\Modules\Operations\Application\Data\SourceHealthRow;
use App\Modules\Operations\Domain\LastRunOutcome;
use App\Modules\Operations\Domain\PolicyReviewState;
use App\Modules\Operations\Domain\SourceHealthEvaluator;
use App\Modules\Operations\Domain\SourceHealthFacts;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;

/**
 * Combines what the Sources and Ingestion modules expose about one source into
 * the row the operations pages show. It reads nothing itself.
 */
final readonly class SourceHealthRowAssembler
{
    public function __construct(
        private SourceHealthEvaluator $evaluator,
        private SourceActionGuard $guard,
        private PolicyGate $gate,
        private PollSchedule $schedule,
        private Clock $clock,
    ) {}

    public function assemble(SourceOverview $source, SourceRunActivity $activity): SourceHealthRow
    {
        $finished = $activity->lastFinished;
        $now = $this->clock->now();
        $terms = $source->policy?->terms;
        $window = $terms?->pollingWindow;
        $assessment = $this->evaluator->assess(new SourceHealthFacts(
            enabled: $source->enabled,
            policyBlocksPolling: $source->policy === null || $this->policyBlocksPolling($source->policy),
            lastFinishedOutcome: $finished === null ? null : LastRunOutcome::from($finished->status->value),
            lastSucceededAt: $activity->lastSucceededAt,
            incidentOpen: $source->health === SourceHealth::Incident,
            pollIntervalSeconds: $this->schedule->intervalSecondsFor($source->code),
            openSecondsSinceLastSuccess: $window === null || $activity->lastSucceededAt === null
                ? null
                : $window->openSecondsBetween($activity->lastSucceededAt, $now),
        ));

        return new SourceHealthRow(
            code: $source->code,
            name: $source->name,
            baseUrl: $source->baseUrl,
            enabled: $source->enabled,
            state: $assessment->state->value,
            stateReason: $assessment->reason,
            policyStatus: $terms?->status->value,
            policyVersion: $source->policy?->version,
            policyReviewState: PolicyReviewState::at($terms?->nextReviewAt, $this->clock->now())->value,
            policyNextReviewAt: $terms?->nextReviewAt,
            lastAttemptedRun: $activity->lastAttempted === null ? null : IngestionRunSummary::fromRun($activity->lastAttempted),
            lastSucceededAt: $activity->lastSucceededAt,
            incidentOpen: $source->health === SourceHealth::Incident,
            enableBlockedReason: $this->guard->enableBlockedReason($source),
            runBlockedReason: $this->guard->runBlockedReason($source),
            pollingWindow: $window === null ? null : new PollingWindowStatus(
                description: $window->describe(),
                open: $window->contains($now),
                nextOpeningAt: $window->contains($now) ? null : $window->nextOpening($now),
            ),
        );
    }

    /**
     * Whether the policy refuses the source for a reason that needs the owner.
     * A closed polling window is the normal state outside working hours, so it
     * is not one.
     */
    private function policyBlocksPolling(SourcePolicy $policy): bool
    {
        $decision = $this->gate->evaluateSource($policy);

        return $decision->isDenied() && $decision->reason !== DenialReason::OutsidePollingWindow;
    }
}
