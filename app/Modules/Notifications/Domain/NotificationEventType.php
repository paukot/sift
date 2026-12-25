<?php

namespace App\Modules\Notifications\Domain;

/**
 * Notification event kinds produced by matching, digests, operations, and diagnostics (docs/07, section 6).
 */
enum NotificationEventType: string
{
    case NewMatch = 'new_match';
    case MaterialChange = 'material_change';
    case HourlyBatch = 'hourly_batch';
    case DailyDigest = 'daily_digest';
    case SourceHealth = 'source_health';
    case SearchReminder = 'search_reminder';
    case Test = 'test';
}
