<?php

namespace App\Modules\Sources\Domain\Failure;

use RuntimeException;
use Throwable;

/**
 * Base of every classified failure raised while talking to or reading a source.
 * Messages are sanitised: they never contain URLs with queries or response bodies.
 */
abstract class SourceFailure extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $sourceCode = null,
        public readonly ?string $reasonCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    abstract public function category(): FailureCategory;

    public function isRetryable(): bool
    {
        return $this->category()->isRetryable();
    }
}
