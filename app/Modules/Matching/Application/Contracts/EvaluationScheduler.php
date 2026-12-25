<?php

namespace App\Modules\Matching\Application\Contracts;

use DateTimeImmutable;

/**
 * Queues evaluation work on the `match` queue. The evaluation time is fixed
 * here, when the work is requested, and travels with the job: a duplicate
 * delivery of the same job therefore has the same input hash and writes nothing.
 */
interface EvaluationScheduler
{
    /**
     * Evaluates the snapshots against the given active preset version, or
     * against every active preset version when none is given.
     *
     * @param  list<string>  $snapshotIds
     * @param  bool  $notify  whether a resulting match may alert the user
     */
    public function evaluateSnapshots(array $snapshotIds, ?string $presetVersionId, DateTimeImmutable $evaluatedAt, bool $notify = true): void;

    /**
     * Evaluates every current snapshot of a non-removed listing against one
     * preset version, in chunks.
     */
    public function recalculatePresetVersion(string $presetVersionId, DateTimeImmutable $evaluatedAt): void;
}
