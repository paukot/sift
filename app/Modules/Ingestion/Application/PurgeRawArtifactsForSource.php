<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\RawArtifactStore;
use App\Shared\Clock\Clock;
use Psr\Log\LoggerInterface;

/**
 * Deletes every active raw body artifact of a source (for example when the
 * source policy is revoked or raw retention is retracted).
 */
final readonly class PurgeRawArtifactsForSource
{
    public function __construct(
        private RawArtifactStore $store,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(string $sourceId): int
    {
        $purged = $this->store->purgeForSource($sourceId, $this->clock->now()->toDateTimeImmutable());

        $this->logger->info('ingestion.raw_artifacts.purged', [
            'source_id' => $sourceId,
            'purged' => $purged,
        ]);

        return $purged;
    }
}
