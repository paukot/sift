<?php

namespace App\Modules\Operations\Application\Data;

/**
 * A follow-up as the home page shows it. Dates are Y-m-d.
 */
final readonly class MyFollowUp
{
    /**
     * @param  string|null  $clusterId  null for a hand-entered application
     */
    public function __construct(
        public ?string $clusterId,
        public string $title,
        public ?string $company,
        public string $dueOn,
        public bool $isOverdue,
        public ?string $nextAction,
    ) {}
}
