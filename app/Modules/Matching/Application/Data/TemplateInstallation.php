<?php

namespace App\Modules\Matching\Application\Data;

/**
 * What installing the templates did: the codes it created and the codes that
 * already existed for the tenant and were left untouched.
 */
final readonly class TemplateInstallation
{
    /**
     * @param  list<string>  $created
     * @param  list<string>  $existing
     */
    public function __construct(
        public array $created,
        public array $existing,
    ) {}
}
