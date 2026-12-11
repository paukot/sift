<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\RunSlot;
use App\Shared\Observability\CorrelationId;

/**
 * Request to poll one source. It holds identifiers only, so it is safe to
 * carry in a job payload.
 */
final readonly class PollRequest
{
    public function __construct(
        public string $sourceCode,
        public RunSlot $slot,
        public CorrelationId $correlationId,
    ) {}

    public function idempotencyKey(): string
    {
        return $this->slot->idempotencyKey($this->sourceCode);
    }
}
