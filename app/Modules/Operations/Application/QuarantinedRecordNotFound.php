<?php

namespace App\Modules\Operations\Application;

use RuntimeException;

final class QuarantinedRecordNotFound extends RuntimeException
{
    public static function withId(string $recordId): self
    {
        return new self("The quarantined record {$recordId} does not exist.");
    }
}
