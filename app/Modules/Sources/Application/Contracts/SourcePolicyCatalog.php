<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Application\Data\SourceDefinition;

/**
 * The declared policy of every source the application knows. It is the one
 * source of truth that the seeder and `sources:publish-policy` read; policy
 * versions in the database are what the gate enforces.
 */
interface SourcePolicyCatalog
{
    /**
     * @return list<SourceDefinition> In a stable order.
     */
    public function definitions(): array;

    public function find(string $sourceCode): ?SourceDefinition;
}
