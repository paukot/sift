<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\AttemptResult;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use DateTimeImmutable;

/**
 * Sanitized audit record for one delivery attempt against Discord.
 */
final readonly class DeliveryAttemptRecord
{
    /**
     * @param  array<string, mixed>  $responseMetadata
     */
    public function __construct(
        public string $id,
        public string $outboxId,
        public int $attemptNumber,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $finishedAt,
        public AttemptResult $result,
        public ?int $httpStatus,
        public ?string $providerMessageId,
        public ?int $retryAfterSeconds,
        public ?DeliveryErrorCode $errorCode,
        public ?string $sanitizedError,
        public array $responseMetadata,
        public DateTimeImmutable $createdAt,
    ) {}
}
