<?php

namespace App\Shared\Observability;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Identifier that ties together every log line of one request, command or job
 * chain (docs/09, section 4). It is always a lowercase UUID, so an untrusted
 * X-Correlation-Id header can never inject arbitrary text into the logs.
 */
final readonly class CorrelationId
{
    private function __construct(public string $value) {}

    public static function generate(): self
    {
        return new self((string) Str::uuid());
    }

    /**
     * @throws InvalidArgumentException When the value is not a UUID.
     */
    public static function fromString(string $value): self
    {
        $normalized = strtolower(trim($value));

        if (! Str::isUuid($normalized)) {
            throw new InvalidArgumentException('A correlation ID must be a UUID.');
        }

        return new self($normalized);
    }

    /**
     * Parse an untrusted value, returning null when it is missing or not a UUID.
     */
    public static function tryFromString(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }

        try {
            return self::fromString($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
