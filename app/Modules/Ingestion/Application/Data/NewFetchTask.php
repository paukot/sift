<?php

namespace App\Modules\Ingestion\Application\Data;

use DateTimeImmutable;

/**
 * A reference that needs a detail fetch, before it is stored as a backlog
 * entry. `lastCheckedAt` is the listing's last detail fetch (null for a new
 * listing) and orders rechecks, oldest first. `relevance` (0-100) is how
 * promising the offer looks to the active presets, and `sourceLastmod` the
 * board's own modification time; both order the backlog within a priority.
 */
final readonly class NewFetchTask
{
    /**
     * @param  array<string, mixed>  $hints
     */
    public function __construct(
        public string $sourceId,
        public string $runId,
        public string $externalId,
        public string $url,
        public int $priority,
        public int $maxAttempts,
        public array $hints = [],
        public ?DateTimeImmutable $lastCheckedAt = null,
        public int $relevance = 0,
        public ?DateTimeImmutable $sourceLastmod = null,
    ) {}
}
