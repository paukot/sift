<?php

namespace App\Modules\Summaries\Domain;

/**
 * State of one summary work item. A gate that closes removes the item instead
 * of adding a state, so it can be requested again once the gate reopens.
 */
enum SummaryJobStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
