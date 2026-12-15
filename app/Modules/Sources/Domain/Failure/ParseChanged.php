<?php

namespace App\Modules\Sources\Domain\Failure;

use Throwable;

/**
 * A required page structure or selector is missing or the board's HTML/XML/JSON
 * shape changed. Distinct from InvalidDomainData, where the structure is present
 * but a field value fails validation. Never retried automatically for the same
 * content; quarantined and tracked toward the circuit breaker threshold.
 */
final class ParseChanged extends SourceFailure
{
    /**
     * @param  array<string, scalar|list<string>|null>  $context  Safe structural hints such as selector or field names, never response bodies.
     */
    public function __construct(
        string $message,
        ?string $sourceCode = null,
        ?string $reasonCode = null,
        ?Throwable $previous = null,
        public readonly array $context = [],
    ) {
        parent::__construct($message, $sourceCode, $reasonCode, $previous);
    }

    public function category(): FailureCategory
    {
        return FailureCategory::ParseChanged;
    }
}
