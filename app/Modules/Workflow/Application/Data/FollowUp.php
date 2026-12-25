<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * A follow-up that is overdue or due soon. Dates are Y-m-d.
 */
final readonly class FollowUp
{
    /**
     * @param  'sift'|'manual'  $kind
     * @param  string  $id  the cluster id of a Sift vacancy, the entry id of a manual one
     */
    public function __construct(
        public string $kind,
        public string $id,
        public string $title,
        public ?string $company,
        public string $dueOn,
        public bool $isOverdue,
        public ?string $nextAction,
        public bool $canBeRejected,
    ) {}
}
