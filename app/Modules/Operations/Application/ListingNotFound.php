<?php

namespace App\Modules\Operations\Application;

use RuntimeException;

final class ListingNotFound extends RuntimeException
{
    public static function withId(string $listingId): self
    {
        return new self("The listing {$listingId} does not exist.");
    }
}
