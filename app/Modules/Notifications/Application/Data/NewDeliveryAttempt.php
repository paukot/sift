<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\AttemptResult;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use DateTimeImmutable;

/**
 * Input payload for recording one notification delivery attempt.
 */
final readonly class NewDeliveryAttempt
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
        public ?int $httpStatus = null,
        public ?string $providerMessageId = null,
        public ?int $retryAfterSeconds = null,
        public ?DeliveryErrorCode $errorCode = null,
        public ?string $sanitizedError = null,
        public array $responseMetadata = [],
    ) {}
}
