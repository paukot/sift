<?php

namespace App\Modules\Matching\Application\Data;

/**
 * One board a vacancy is listed on, as a choice for "where did you apply".
 */
final readonly class FeedBoard
{
    public function __construct(
        public string $listingId,
        public string $sourceName,
        public bool $isLive,
    ) {}
}
