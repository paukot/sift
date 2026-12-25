<?php

namespace App\Modules\Operations\Application\Data;

/**
 * A follow-up as the home page shows it. Dates are Y-m-d.
 */
final readonly class MyFollowUp
{
    /**
     * @param  bool  $isManual  whether it is a hand-entered application, so the id is that of the entry and not of a vacancy
     * @param  bool  $canBeRejected  whether the user has applied, so the answer can be a rejection
     */
    public function __construct(
        public string $id,
        public bool $isManual,
        public string $title,
        public ?string $company,
        public string $dueOn,
        public bool $isOverdue,
        public ?string $nextAction,
        public bool $canBeRejected,
    ) {}
}
