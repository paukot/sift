<?php

namespace App\Modules\Sources\Infrastructure\Models;

use LogicException;

/**
 * Raised when code tries to change or delete a published policy version.
 */
final class ImmutablePolicyVersion extends LogicException
{
    public static function cannotChange(): self
    {
        return new self('A published source policy version is immutable: only effective_to may be set, once, to close it.');
    }

    public static function cannotDelete(): self
    {
        return new self('A published source policy version cannot be deleted.');
    }
}
