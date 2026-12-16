<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Explicit admin override for an unordered pair of source listings.
 */
enum OverrideKind: string
{
    case Same = 'same';
    case Different = 'different';
}
