<?php

namespace App\Modules\Operations\Application\Contracts;

/**
 * The audit trail of what retention and revocation removed.
 */
interface RetentionLog
{
    /**
     * @param  array<string, int>  $counts
     */
    public function record(string $kind, ?string $sourceCode, ?string $reason, array $counts): void;
}
