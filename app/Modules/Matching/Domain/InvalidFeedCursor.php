<?php

namespace App\Modules\Matching\Domain;

use InvalidArgumentException;

final class InvalidFeedCursor extends InvalidArgumentException
{
    public static function malformed(): self
    {
        return new self('The feed cursor is not valid.');
    }
}
