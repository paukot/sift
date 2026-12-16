<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * Which applications to show and in what order.
 */
final readonly class ApplicationQuery
{
    /**
     * @param  'applied'|'stage'|'follow_up'  $sort
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public ?string $stage = null,
        public ?string $kind = null,
        public string $sort = 'applied',
        public string $direction = 'desc',
    ) {}
}
