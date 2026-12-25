<?php

namespace App\Modules\Operations\Domain;

use App\Shared\Clock\Clock;

/**
 * Judges the health of one source (docs/09, sections 4 and 5). The first rule
 * that applies wins:
 *
 * 1. Kill switch off: disabled.
 * 2. The policy gate refuses the source: blocked.
 * 3. No run has finished yet: never run.
 * 4. The circuit breaker paused the source: blocked, until the pause ends by itself.
 * 5. The last finished run failed, was blocked or was partial, or an incident is open: degraded.
 * 6. No successful run within twice the poll interval: degraded. For a source with a
 *    polling window only the time the window was open counts.
 * 7. Otherwise: healthy.
 *
 * A closed polling window is not a fault: it never blocks or degrades a source.
 * Only the kill switch and the policy stop a source until the admin acts.
 */
final readonly class SourceHealthEvaluator
{
    /** A source is stale when its last success is older than this many poll intervals. */
    private const STALE_AFTER_INTERVALS = 2;

    public function __construct(private Clock $clock) {}

    public function assess(SourceHealthFacts $facts): SourceHealthAssessment
    {
        if (! $facts->enabled) {
            return new SourceHealthAssessment(SourceHealthState::Disabled, 'The kill switch is off, so the source is never polled.');
        }

        if ($facts->policyBlocksPolling) {
            return new SourceHealthAssessment(SourceHealthState::Blocked, 'The source policy does not allow polling.');
        }

        if ($facts->circuitOpen) {
            $reason = $facts->circuitReason ?? 'failures';

            return new SourceHealthAssessment(SourceHealthState::Blocked, 'Paused after '.str_replace('_', ' ', $reason).'. The next try starts by itself when the pause ends.');
        }

        if ($facts->lastFinishedOutcome === null) {
            return new SourceHealthAssessment(SourceHealthState::NeverRun, 'No run has finished yet.');
        }

        if ($facts->lastFinishedOutcome === LastRunOutcome::Blocked) {
            return new SourceHealthAssessment(SourceHealthState::Degraded, 'The last run was blocked. The next one starts by itself.');
        }

        if (in_array($facts->lastFinishedOutcome, [LastRunOutcome::Failed, LastRunOutcome::Partial], true)) {
            return new SourceHealthAssessment(SourceHealthState::Degraded, 'The last run '.$facts->lastFinishedOutcome->value.'.');
        }

        if ($facts->incidentOpen) {
            return new SourceHealthAssessment(SourceHealthState::Degraded, 'An incident is open for this source.');
        }

        if ($facts->lastSucceededAt === null) {
            return new SourceHealthAssessment(SourceHealthState::Degraded, 'No run has succeeded yet.');
        }

        $staleAfterSeconds = $facts->pollIntervalSeconds * self::STALE_AFTER_INTERVALS;
        $secondsSinceSuccess = $facts->openSecondsSinceLastSuccess
            ?? $this->clock->now()->getTimestamp() - $facts->lastSucceededAt->getTimestamp();

        if ($secondsSinceSuccess > $staleAfterSeconds) {
            return new SourceHealthAssessment(SourceHealthState::Degraded, 'The last success is older than twice the poll interval.');
        }

        return new SourceHealthAssessment(SourceHealthState::Healthy, 'The last run succeeded within twice the poll interval.');
    }
}
