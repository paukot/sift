<?php

namespace App\Modules\Sources\Domain;

/**
 * Outcome of a policy gate check.
 */
final readonly class PolicyDecision
{
    private function __construct(
        public ?DenialReason $reason,
        public ?string $detail,
        public ?int $retryAfterSeconds,
    ) {}

    public static function allow(): self
    {
        return new self(null, null, null);
    }

    public static function deny(DenialReason $reason, string $detail, ?int $retryAfterSeconds = null): self
    {
        return new self($reason, $detail, $retryAfterSeconds);
    }

    public function isAllowed(): bool
    {
        return $this->reason === null;
    }

    public function isDenied(): bool
    {
        return $this->reason !== null;
    }
}
