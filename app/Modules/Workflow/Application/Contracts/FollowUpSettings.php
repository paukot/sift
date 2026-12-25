<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\FollowUpSetting;

/**
 * What the user chose on their account about follow-ups, and the timezone
 * their days are counted in.
 */
interface FollowUpSettings
{
    public function of(string $userId): FollowUpSetting;
}
