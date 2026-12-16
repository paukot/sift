<?php

namespace App\Modules\Notifications\Domain;

/**
 * Cadence configured on a notification rule (docs/07, section 9).
 */
enum DeliveryMode: string
{
    case Immediate = 'immediate';
    case HourlyBatch = 'hourly_batch';
    case DailyDigest = 'daily_digest';
}
