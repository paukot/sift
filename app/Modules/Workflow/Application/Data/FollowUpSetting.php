<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeZone;

final readonly class FollowUpSetting
{
    /**
     * @param  int|null  $days  how long after applying a follow-up is set, or null when that is turned off
     */
    public function __construct(
        public ?int $days,
        public DateTimeZone $timezone,
    ) {}
}
