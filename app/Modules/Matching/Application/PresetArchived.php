<?php

namespace App\Modules\Matching\Application;

use RuntimeException;

/**
 * An archived preset is read-only: its history stays viewable and it can be
 * duplicated, but nothing about it changes any more.
 */
final class PresetArchived extends RuntimeException
{
    public static function cannotChange(): self
    {
        return new self('This preset is archived and cannot be changed. Duplicate it to work with a copy.');
    }
}
