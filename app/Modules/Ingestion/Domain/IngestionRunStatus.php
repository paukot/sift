<?php

namespace App\Modules\Ingestion\Domain;

/**
 * Lifecycle of an ingestion run (docs/05, section 4).
 *
 * Queued and Running are in progress. A queued run may be picked up again,
 * for example after a retryable failure. Every other status is final: the
 * run is never reopened, so a redelivered job is a no-op.
 */
enum IngestionRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Blocked = 'blocked';
    case Cancelled = 'cancelled';
    case Partial = 'partial';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Queued, self::Running => false,
            self::Succeeded, self::Failed, self::Blocked, self::Cancelled, self::Partial => true,
        };
    }

    /**
     * Only a run that completed its acquisition may count as a successful
     * observation. Failed, blocked, cancelled and partial runs never increase
     * a missing counter (docs/04, section 4.5).
     */
    public function isSuccessfulObservation(): bool
    {
        return $this === self::Succeeded;
    }
}
