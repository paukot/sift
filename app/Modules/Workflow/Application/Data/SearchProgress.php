<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * Where the user's search stands: what needs a follow-up and how many
 * applications are at each live stage.
 */
final readonly class SearchProgress
{
    /**
     * @param  list<FollowUp>  $followUps  earliest first
     * @param  array<string, int>  $inProgress  count by stage, in stage order
     */
    public function __construct(
        public array $followUps,
        public array $inProgress,
    ) {}
}
