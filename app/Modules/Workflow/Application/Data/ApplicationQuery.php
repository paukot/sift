<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * Which applications to show and in what order.
 */
final readonly class ApplicationQuery
{
    public const PER_PAGE = 25;

    /**
     * @param  'applied'|'stage'|'follow_up'|'quiet'  $sort
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public ?string $stage = null,
        public ?string $kind = null,
        public string $sort = 'applied',
        public string $direction = 'desc',
        public int $page = 1,
        public int $perPage = self::PER_PAGE,
    ) {}
}
