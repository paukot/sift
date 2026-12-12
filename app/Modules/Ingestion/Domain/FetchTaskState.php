<?php

namespace App\Modules\Ingestion\Domain;

/**
 * State of one detail-fetch task (table ingestion_fetch_tasks).
 *
 * Pending and Running are open: at most one open task exists per source and
 * external id. A pending task is either a backlog entry (not yet activated by
 * a run) or waiting for its not-before time. Done, Failed and Skipped are final.
 */
enum FetchTaskState: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Running;
    }
}
