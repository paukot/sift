<?php

namespace App\Modules\Listings\Application\Contracts;

use App\Modules\Listings\Application\Data\EmployerRef;

interface EmployerRepository
{
    /**
     * Returns the id of the employer a source's spelling belongs to, creating
     * the employer and the source's alias when needed. Safe against concurrent
     * calls for the same name: a known alias of the source wins, then the
     * employer with the same normalized name, otherwise a new employer.
     */
    public function resolve(string $sourceId, string $displayName, string $normalizedName): string;

    /**
     * Returns unique normalized aliases keyed by employer id.
     *
     * @param  list<string>  $employerIds
     * @return array<string, list<string>>
     */
    public function aliasesForEmployers(array $employerIds): array;

    public function find(string $employerId): ?EmployerRef;

    public function findByNormalizedName(string $normalizedName): ?EmployerRef;

    /**
     * @param  string  $term  a normalized name fragment
     * @return list<string> names of matching employers, those starting with the term first
     */
    public function suggestNames(string $term, int $limit): array;
}
