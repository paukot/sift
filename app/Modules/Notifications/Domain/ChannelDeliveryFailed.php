<?php

namespace App\Modules\Notifications\Domain;

use RuntimeException;

/**
 * Classified transport failure for a notification channel delivery attempt (docs/07, section 10).
 * Always sanitizes its message and metadata so credentials never leak.
 */
final class ChannelDeliveryFailed extends RuntimeException
{
    /** @var array<string, mixed> */
    public readonly array $responseMetadata;

    /**
     * @param  array<string, mixed>  $responseMetadata
     * @param  list<string>  $explicitSecrets
     */
    public function __construct(
        string $message,
        public readonly DeliveryErrorCode $errorCode,
        public readonly bool $retryable,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?int $httpStatus = null,
        array $responseMetadata = [],
        array $explicitSecrets = [],
    ) {
        parent::__construct(SecretRedactor::redact($message, $explicitSecrets));
        $redacted = SecretRedactor::redactArray($responseMetadata, $explicitSecrets);
        /** @var array<string, mixed> $typed */
        $typed = $redacted;
        $this->responseMetadata = $typed;
    }
}
