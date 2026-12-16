<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * When the user looked at the feed: the visit that is running and the one
 * before it. A visit lasts until the feed has not been opened for half an hour,
 * so paging and filtering never move the line between seen and new.
 */
final readonly class FeedVisit
{
    public const SESSION_MINUTES = 30;

    public function __construct(
        public ?DateTimeImmutable $lastVisitedAt = null,
        public ?DateTimeImmutable $previousVisitedAt = null,
    ) {}

    /**
     * The visit times after the feed is opened at `$now`. What is newer than
     * `previousVisitedAt` of the result has not been seen before.
     */
    public function openedAt(DateTimeImmutable $now): self
    {
        if ($this->lastVisitedAt !== null && $this->lastVisitedAt >= $now->modify('-'.self::SESSION_MINUTES.' minutes')) {
            return $this;
        }

        return new self($now, $this->lastVisitedAt);
    }
}
