<?php

namespace App\Modules\Notifications\Domain;

/**
 * Deterministic hourly-batch or daily-digest payload.
 */
final readonly class RenderedDigestPayload
{
    /**
     * @param  list<RenderedDigestItem>  $items
     */
    public function __construct(
        public string $title,
        public string $windowLabel,
        public array $items,
        public int $totalCount,
        public string $appFeedUrl,
    ) {}
}
