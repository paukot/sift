<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use App\Modules\Ingestion\Domain\FetchTaskState;
use DateTimeImmutable;

/**
 * Read model of one detail-fetch task. `activatedAt` is null while the task is
 * a backlog entry that no run has taken on yet. `relevance` (0-100) and
 * `sourceLastmod` order the backlog within a priority.
 */
final readonly class FetchTask
{
    /**
     * @param  array<string, mixed>  $hints
     */
    public function __construct(
        public string $id,
        public string $sourceId,
        public string $runId,
        public string $externalId,
        public string $url,
        public FetchTaskState $state,
        public int $priority,
        public int $attempts,
        public int $maxAttempts,
        public ?DateTimeImmutable $notBefore,
        public ?DateTimeImmutable $activatedAt,
        public ?DateTimeImmutable $dispatchedAt,
        public ?DateTimeImmutable $lastCheckedAt,
        public array $hints,
        public ?string $lastErrorCode,
        public ?FetchTaskOutcome $outcome,
        public ?int $httpStatus,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public int $relevance = 0,
        public ?DateTimeImmutable $sourceLastmod = null,
    ) {}

    public function isActivated(): bool
    {
        return $this->activatedAt !== null;
    }
}
