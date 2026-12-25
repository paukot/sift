<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * How often a company has posted a title, closed vacancies included.
 */
final readonly class PostingHistory
{
    public function __construct(
        public int $timesPosted,
        public ?DateTimeImmutable $firstPostedAt,
    ) {}
}
