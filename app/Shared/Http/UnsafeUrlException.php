<?php

namespace App\Shared\Http;

use RuntimeException;

final class UnsafeUrlException extends RuntimeException
{
    public function __construct(public readonly UnsafeUrlReason $reason, string $message)
    {
        parent::__construct($message);
    }
}
