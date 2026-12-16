<?php

namespace App\Modules\Workflow\Application\Data;

final readonly class BlockedEmployersView
{
    /**
     * @param  list<BlockedEmployer>  $blocks  newest first
     * @param  list<string>  $suggestions  stored employer names
     */
    public function __construct(
        public array $blocks,
        public array $suggestions,
    ) {}
}
