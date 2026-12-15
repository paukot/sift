<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * What the feed orders by (docs/06, section 5): score, then source publication
 * time, then first-seen time, newest first, and finally the cluster id so that
 * two entries can never tie. Nothing here depends on row order.
 */
final readonly class FeedRankKey
{
    public function __construct(
        public int $score,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public string $clusterId,
    ) {}

    /**
     * A comparison for usort: negative when $left ranks before $right. Score
     * descending, publication descending with unpublished last, first seen
     * descending, cluster id ascending.
     */
    public static function compare(self $left, self $right): int
    {
        if ($left->score !== $right->score) {
            return $right->score <=> $left->score;
        }

        $leftPublished = $left->publishedAt?->getTimestamp();
        $rightPublished = $right->publishedAt?->getTimestamp();

        if ($leftPublished !== $rightPublished) {
            if ($leftPublished === null) {
                return 1;
            }

            if ($rightPublished === null) {
                return -1;
            }

            return $rightPublished <=> $leftPublished;
        }

        if ($left->firstSeenAt->getTimestamp() !== $right->firstSeenAt->getTimestamp()) {
            return $right->firstSeenAt->getTimestamp() <=> $left->firstSeenAt->getTimestamp();
        }

        return strcmp($left->clusterId, $right->clusterId);
    }
}
