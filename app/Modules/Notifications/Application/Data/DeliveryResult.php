<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * Sanitized transport outcome returned on a successful notification delivery.
 */
final readonly class DeliveryResult
{
    /**
     * @param  array<string, mixed>  $responseMetadata
     */
    public function __construct(
        public DeliveryReceipt $receipt,
        public ?int $httpStatus = null,
        public array $responseMetadata = [],
    ) {}
}
