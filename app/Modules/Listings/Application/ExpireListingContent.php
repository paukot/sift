<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Domain\SnapshotTextExpired;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Applies the normalized-history retention of one source (docs/09, section 6).
 * Rows are redacted rather than deleted: listings carry the owner's notes,
 * statuses and merge history, which live until the owner deletes them. Old
 * observations are deleted, since the daily facts already aggregate them.
 */
final readonly class ExpireListingContent
{
    private const BATCH = 500;

    public function __construct(
        private SnapshotRepository $snapshots,
        private ObservationRepository $observations,
        private Dispatcher $events,
    ) {}

    /**
     * @return array{snapshots_redacted: int, observations_deleted: int}
     */
    public function __invoke(string $sourceId, DateTimeImmutable $cutoff): array
    {
        $redacted = 0;

        // A redacted snapshot no longer matches, so each pass takes the next batch.
        while (($ids = $this->snapshots->expiredWithText($sourceId, $cutoff, self::BATCH)) !== []) {
            $this->snapshots->redact($ids);
            $this->events->dispatch(new SnapshotTextExpired($ids));
            $redacted += count($ids);
        }

        return [
            'snapshots_redacted' => $redacted,
            'observations_deleted' => $this->observations->deleteBefore($sourceId, $cutoff),
        ];
    }
}
