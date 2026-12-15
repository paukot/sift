<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Domain\ClusterChanged;
use App\Modules\Deduplication\Domain\ClusterChangeReason;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Brings a cluster in step with its members (docs/06, section 8): it is active
 * while any member listing is live (active or stale), closed when every member
 * is removed; its last-active time is the latest sighting of any member; its
 * representative is the best member by the selection order.
 *
 * Everything is derived from the members' stored state, so the call is
 * idempotent and can run after any event. It writes and announces only what
 * changed.
 */
final readonly class SyncClusterActivity
{
    public function __construct(
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private SelectRepresentative $selectRepresentative,
        private Dispatcher $events,
        private Clock $clock,
    ) {}

    /**
     * @return list<ClusterChangeReason> what changed, empty when the cluster was already in step
     */
    public function __invoke(string $clusterId): array
    {
        $changes = DB::transaction(function () use ($clusterId): array {
            $cluster = $this->clusters->lock($clusterId);

            if ($cluster === null) {
                return [];
            }

            $facts = $this->snapshots->currentForListings($this->clusters->memberListingIds($clusterId));

            if ($facts === []) {
                return [];
            }

            $anyLive = false;
            $lastActive = reset($facts)->lastSeenAt;

            foreach ($facts as $snapshot) {
                $anyLive = $anyLive || $snapshot->lifecycleStatus->isLive();
                $lastActive = max($lastActive, $snapshot->lastSeenAt);
            }

            $status = ClusterStatus::forMembers($anyLive);
            $representative = ($this->selectRepresentative)($facts);

            $changes = [];

            if ($status !== $cluster->status) {
                $changes[] = ClusterChangeReason::Status;
            }

            if ($representative !== $cluster->representativeListingId) {
                $changes[] = ClusterChangeReason::Representative;
            }

            if ($lastActive != $cluster->lastActiveAt) {
                $changes[] = ClusterChangeReason::Activity;
            }

            if ($changes !== []) {
                $this->clusters->update($clusterId, $representative, $status, $lastActive, $this->clock->now()->toDateTimeImmutable());
            }

            return $changes;
        });

        if ($changes !== []) {
            DB::afterCommit(function () use ($clusterId, $changes): void {
                foreach ($changes as $reason) {
                    $this->events->dispatch(new ClusterChanged($clusterId, $reason));
                }
            });
        }

        return $changes;
    }
}
