<?php

namespace App\Modules\Sources\Domain\Failure;

/**
 * The source answered 401/403 or served a CAPTCHA or bot challenge. The run
 * must stop and open an incident; nothing may try to get around it.
 */
final class AccessBlocked extends SourceFailure
{
    public function category(): FailureCategory
    {
        return FailureCategory::AccessBlocked;
    }
}
