<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\FollowUpSettings;
use App\Modules\Workflow\Application\Data\FollowUpSetting;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

final class DatabaseFollowUpSettings implements FollowUpSettings
{
    public function of(string $userId): FollowUpSetting
    {
        $user = DB::table('users')->where('id', $userId)->first(['follow_up_days', 'timezone']);

        return new FollowUpSetting(
            days: isset($user->follow_up_days) ? (int) $user->follow_up_days : null,
            timezone: new DateTimeZone((string) ($user->timezone ?? 'UTC')),
        );
    }
}
