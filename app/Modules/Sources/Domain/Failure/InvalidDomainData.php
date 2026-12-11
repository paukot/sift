<?php

namespace App\Modules\Sources\Domain\Failure;

/**
 * Source data that cannot become a valid canonical value. It is quarantined;
 * a missing or malformed value is never invented.
 */
final class InvalidDomainData extends SourceFailure
{
    public function category(): FailureCategory
    {
        return FailureCategory::InvalidDomainData;
    }
}
