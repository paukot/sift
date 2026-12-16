<?php

namespace App\Modules\Operations\Application\Data;

final readonly class MySearch
{
    /**
     * @param  list<MyFollowUp>  $followUps  earliest first
     * @param  array<string, int>  $inProgress  number of applications by stage, in stage order
     * @param  bool  $hasVisitedFeed  false until the feed has been opened once, when nothing can be new
     * @param  list<MyMatch>  $bestMatches  the highest scoring of the new ones
     */
    public function __construct(
        public array $followUps,
        public array $inProgress,
        public bool $hasVisitedFeed,
        public int $newMatchCount,
        public array $bestMatches,
    ) {}
}
