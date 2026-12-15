<?php

namespace App\Modules\Workflow\Domain;

use DateTimeImmutable;

/**
 * One immutable entry of a vacancy's status timeline: what it was, what it
 * became, how and when. A first move out of the untouched state records `New`
 * as the old status.
 */
final readonly class JobStateChange
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $clusterId,
        public JobStatus $from,
        public JobStatus $to,
        public ChangeOrigin $origin,
        public ?string $reason,
        public DateTimeImmutable $occurredAt,
    ) {}
}
