<?php

namespace App\Modules\Sources\Domain\Failure;

/**
 * The response broke a size, content-type or redirect limit, so it no longer
 * looks like what the adapter expects. It is not retried.
 */
final class ResponseRejected extends SourceFailure
{
    public function category(): FailureCategory
    {
        return FailureCategory::ParseChanged;
    }
}
