<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Domain\ListingTextPurged;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

/**
 * Deletes stored listing descriptions for a source when policy retracts
 * `store_description` (docs/05, section 13). Keeps `description_hash` so
 * change detection keeps working without stored text.
 */
final readonly class PurgeListingText
{
    public function __construct(
        private SnapshotRepository $snapshots,
        private LoggerInterface $logger,
        private Dispatcher $events,
    ) {}

    public function __invoke(string $sourceId): int
    {
        $cleared = $this->snapshots->clearDescriptionsForSource($sourceId);
        $this->events->dispatch(new ListingTextPurged($sourceId));

        $this->logger->info('listings.description.purged', [
            'source_id' => $sourceId,
            'snapshots_cleared' => $cleared,
        ]);

        return $cleared;
    }
}
