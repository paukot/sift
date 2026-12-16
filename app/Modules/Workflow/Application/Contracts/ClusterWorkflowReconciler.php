<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\WorkflowRejected;
use DateTimeImmutable;

/**
 * Reconciles private owner workflow state, notes, tags and follow-up dates
 * when two vacancy clusters merge (decision D2).
 */
interface ClusterWorkflowReconciler
{
    /**
     * Picks the preferred surviving cluster according to owner workflow state:
     * if only one cluster has owner state, it survives; if both do, the one
     * with the more recent owner event survives; if neither has state, null.
     */
    public function preferredSurvivor(string $clusterA, string $clusterB): ?string;

    /**
     * Moves notes and tags onto the survivor (enforcing the 10-tag cap
     * atomically before mutating anything), reconciles state and earliest
     * follow-up date, and appends an immutable `merge` timeline event on the
     * survivor without mutating absorbed events.
     *
     * @throws WorkflowRejected when reconciling tags would exceed the per-vacancy cap
     */
    public function reconcile(string $survivorClusterId, string $absorbedClusterId, DateTimeImmutable $at): void;
}
