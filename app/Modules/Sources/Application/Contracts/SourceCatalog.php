<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Application\Data\SourceOverview;

/**
 * Read-only view of the registered sources, each with its open policy version.
 * Implementations load the policy with the source, so listing N sources costs
 * a constant number of queries.
 */
interface SourceCatalog
{
    /**
     * Every source in a stable order (by name, then code).
     *
     * @return list<SourceOverview>
     */
    public function all(): array;

    public function find(string $sourceCode): ?SourceOverview;
}
