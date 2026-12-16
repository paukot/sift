<?php

namespace App\Modules\Operations\Domain;

/**
 * The state the admin sees for one source on the operations page.
 *
 * It is derived from the kill switch, the policy and the run history, and is
 * not stored. It differs from the Sources module's SourceHealth, which only
 * records what the last run observed.
 */
enum SourceHealthState: string
{
    case Healthy = 'healthy';
    case Degraded = 'degraded';
    case Blocked = 'blocked';
    case Disabled = 'disabled';
    case NeverRun = 'never_run';
}
