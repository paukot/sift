<?php

namespace App\Modules\Listings\Application\Contracts;

interface EmployerRepository
{
    /**
     * Returns the id of the employer a source's spelling belongs to, creating
     * the employer and the source's alias when needed. Safe against concurrent
     * calls for the same name: a known alias of the source wins, then the
     * employer with the same normalized name, otherwise a new employer.
     */
    public function resolve(string $sourceId, string $displayName, string $normalizedName): string;
}
