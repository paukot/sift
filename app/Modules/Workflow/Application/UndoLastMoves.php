<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\InvalidJobTransition;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Takes back the last move of each vacancy, all or nothing. Only a move the
 * user made can be undone, and only while it is still the latest thing that
 * happened, so undoing twice never walks further back through the timeline.
 * The timeline keeps both events.
 */
final readonly class UndoLastMoves
{
    public function __construct(
        private JobStateRepository $states,
        private JobStateWriter $write,
        private Clock $clock,
    ) {}

    /**
     * @param  list<string>  $clusterIds
     *
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, array $clusterIds): void
    {
        $clusterIds = array_values(array_unique($clusterIds));
        sort($clusterIds);
        $now = $this->clock->now()->toDateTimeImmutable();

        DB::transaction(function () use ($userId, $clusterIds, $now): void {
            foreach ($clusterIds as $clusterId) {
                $before = $this->states->lock($userId, $clusterId);
                $last = $before === null ? null : ($this->states->history($userId, $clusterId)[0] ?? null);

                if ($before === null || $last === null || $last->to !== $before->status || ! in_array($last->origin, [ChangeOrigin::Manual, ChangeOrigin::Bulk], true)) {
                    throw new WorkflowRejected('There is nothing left to undo.');
                }

                try {
                    $after = $before->undoneTo($last->from, $now);
                } catch (InvalidJobTransition $invalid) {
                    throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
                }

                ($this->write)($before, $after, ChangeOrigin::Restore, null);
            }
        });
    }
}
