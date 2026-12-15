<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\BulkOutcome;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Marks many vacancies seen or dismisses them in one action. It is all or
 * nothing: every id must be an existing vacancy, otherwise nothing changes. A
 * vacancy that cannot make the move (an applied one cannot be dismissed, a
 * saved one is not marked seen) is skipped and reported, never forced. Every
 * change is a timeline event of its own, with the origin `bulk`.
 */
final readonly class BulkTransitionJobs
{
    public const MAX_VACANCIES = 200;

    public const ACTIONS = ['seen' => JobStatus::Seen, 'dismiss' => JobStatus::Dismissed];

    public function __construct(
        private ClusterRepository $clusters,
        private JobStateRepository $states,
        private JobStateWriter $write,
        private Clock $clock,
    ) {}

    /**
     * @param  list<string>  $clusterIds
     * @param  string  $action  `seen` or `dismiss`
     *
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function __invoke(string $userId, array $clusterIds, string $action): BulkOutcome
    {
        $target = self::ACTIONS[$action] ?? throw new WorkflowRejected("{$action} is not a bulk action.");

        $clusterIds = array_values(array_unique($clusterIds));
        sort($clusterIds);

        if ($clusterIds === []) {
            throw new WorkflowRejected('Select at least one vacancy.');
        }

        if (count($clusterIds) > self::MAX_VACANCIES) {
            throw new WorkflowRejected('A bulk action covers at most '.self::MAX_VACANCIES.' vacancies.');
        }

        $now = $this->clock->now()->toDateTimeImmutable();

        return DB::transaction(function () use ($userId, $clusterIds, $target, $now): BulkOutcome {
            $changed = [];
            $skipped = [];

            foreach ($clusterIds as $clusterId) {
                if ($this->clusters->find($clusterId) === null) {
                    throw new WorkflowItemNotFound('A selected vacancy was not found; nothing was changed.');
                }

                $before = $this->states->lock($userId, $clusterId);

                if (! ($before === null ? JobStatus::New : $before->status)->canMoveTo($target)) {
                    $skipped[] = $clusterId;

                    continue;
                }

                $before ??= $this->states->create($userId, $clusterId, $now);
                ($this->write)($before, $before->transitionedTo($target, $now), ChangeOrigin::Bulk, null);
                $changed[] = $clusterId;
            }

            return new BulkOutcome($changed, $skipped);
        });
    }
}
