<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Marks every live listing of a revoked source removed. No run will ever look
 * at them again, so without this they would stay "active" for ever. The reason
 * code keeps analytics from reading it as the market shrinking.
 */
final readonly class RetireSourceListings
{
    public const REASON = 'source_revoked';

    public function __construct(
        private ListingRepository $listings,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    public function __invoke(string $sourceId): int
    {
        return DB::transaction(function () use ($sourceId): int {
            $now = $this->clock->now();
            $events = [];

            foreach ($this->listings->liveListings($sourceId) as $tracked) {
                $this->listings->changeStatus($tracked->listingId, $tracked->status, LifecycleStatus::Removed, self::REASON, null, $now);
                $events[] = new ListingLifecycleChanged($tracked->listingId, $sourceId, $tracked->status, LifecycleStatus::Removed, self::REASON, null);
            }

            DB::afterCommit(function () use ($events): void {
                foreach ($events as $event) {
                    $this->events->dispatch($event);
                }
            });

            return count($events);
        });
    }
}
