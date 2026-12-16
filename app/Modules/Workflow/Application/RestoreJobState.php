<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\InvalidJobTransition;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Brings a dismissed or archived vacancy back to the status it had before. The
 * previous status is read from the timeline (including merged lineage), so a
 * vacancy archived after a rejection returns as rejected, and one dismissed
 * untouched returns as new. The restore is an event of its own.
 */
final readonly class RestoreJobState
{
    public function __construct(
        private ClusterDirectory $clusters,
        private JobStateRepository $states,
        private JobStateWriter $write,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowItemNotFound when the user has no state for the vacancy
     * @throws WorkflowRejected when the vacancy is not dismissed or archived
     */
    public function __invoke(string $userId, string $clusterId): void
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        DB::transaction(function () use ($userId, $clusterId, $now): void {
            $before = $this->states->lock($userId, $clusterId) ?? throw new WorkflowItemNotFound('That vacancy has nothing to restore.');

            $lineage = $this->clusters->lineageClusterIds($clusterId);

            if ($lineage === []) {
                $lineage = [$clusterId];
            }

            $previous = $this->states->statusBeforeLastEntryIntoForClusters($userId, $lineage, $before->status);

            if ($previous === null || $previous->isHolding()) {
                $previous = JobStatus::New;
            }

            try {
                $after = $before->restoredTo($previous, $now);
            } catch (InvalidJobTransition $invalid) {
                throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
            }

            ($this->write)($before, $after, ChangeOrigin::Restore, null);
        });
    }
}
