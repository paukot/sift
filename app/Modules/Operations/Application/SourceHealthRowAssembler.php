<?php

namespace App\Modules\Operations\Application;

use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Ingestion\Application\Data\SourceRunMetrics;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Operations\Application\Data\AdapterHealthMetrics;
use App\Modules\Operations\Application\Data\CircuitStatus;
use App\Modules\Operations\Application\Data\IngestionRunSummary;
use App\Modules\Operations\Application\Data\PollingWindowStatus;
use App\Modules\Operations\Application\Data\SourceHealthRow;
use App\Modules\Operations\Application\Data\SourceListingCounts;
use App\Modules\Operations\Domain\LastRunOutcome;
use App\Modules\Operations\Domain\PolicyReviewState;
use App\Modules\Operations\Domain\SourceHealthEvaluator;
use App\Modules\Operations\Domain\SourceHealthFacts;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Domain\CircuitState;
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
        private ManualRunCooldown $cooldown,
        private Clock $clock,
    ) {}

    public function assemble(
        SourceOverview $source,
        SourceRunActivity $activity,
        ?SourceRunMetrics $runMetrics = null,
        int $openQuarantineCount = 0,
        ?SourceListingCounts $listingCounts = null,
    ): SourceHealthRow {
        $finished = $activity->lastFinished;
        $now = $this->clock->now();
        $nowImmutable = $now->toDateTimeImmutable();
        $terms = $source->policy?->terms;
        $window = $terms?->pollingWindow;
        $circuit = $source->circuitState();
        $effectiveCircuitState = $circuit->effectiveStateAt($nowImmutable);
        $circuitOpen = $effectiveCircuitState === CircuitState::Open;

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
            circuitOpen: $circuitOpen,
            circuitReason: $circuit->reason,
        ));

        $metrics = $runMetrics ?? SourceRunMetrics::empty();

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
            runAvailableAt: $this->cooldown->availableAt($source->code),
            pollingWindow: $window === null ? null : new PollingWindowStatus(
                description: $window->describe(),
                open: $window->contains($now),
                nextOpeningAt: $window->contains($now) ? null : $window->nextOpening($now),
            ),
            circuit: new CircuitStatus(
                state: $effectiveCircuitState->value,
                reason: $circuit->reason,
                openedAt: $circuit->openedAt,
                cooldownEndsAt: $circuit->cooldownEndsAt(),
                failureStreak: $circuit->state === CircuitState::Closed ? 0 : $circuit->failureStreak(),
                resetAllowed: $circuit->state !== CircuitState::Closed,
            ),
            metrics: new AdapterHealthMetrics(
                recentRunsTotal: $metrics->recentRunsTotal,
                recentRunsSucceeded: $metrics->recentRunsSucceeded,
                recentParseFailures: $metrics->recentParseFailures,
                openQuarantineCount: $openQuarantineCount,
                lastCompleteRunAt: $metrics->lastCompleteRunAt,
            ),
            listingCounts: $listingCounts ?? SourceListingCounts::empty(),
        );
    }

    /**
     * Whether the policy refuses the source for a reason that needs the admin.
     * A closed polling window is the normal state outside working hours, and an
     * open circuit breaker has its own explicit health judgement.
     */
    private function policyBlocksPolling(SourcePolicy $policy): bool
    {
        $decision = $this->gate->evaluateSource($policy);

        return $decision->isDenied()
            && $decision->reason !== DenialReason::OutsidePollingWindow
            && $decision->reason !== DenialReason::CircuitOpen;
    }
}
