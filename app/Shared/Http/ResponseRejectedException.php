<?php

namespace App\Shared\Http;

use RuntimeException;

final class ResponseRejectedException extends RuntimeException
{
    public function __construct(public readonly ResponseRejectionReason $reason, string $message)
    {
        parent::__construct($message);
    }
}
