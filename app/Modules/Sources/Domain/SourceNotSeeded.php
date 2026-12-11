<?php

namespace App\Modules\Sources\Domain;

use DomainException;

/**
 * The catalog declares a source that has no row in the database yet.
 */
final class SourceNotSeeded extends DomainException
{
    public static function withCode(string $sourceCode): self
    {
        return new self(sprintf('The source "%s" is in the policy catalog but not in the database. Run "php artisan db:seed --class=SourceSeeder" first.', $sourceCode));
    }
}
