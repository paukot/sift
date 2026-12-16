<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\CatalogPublication;
use App\Modules\Sources\Application\Data\SourceDefinition;
use App\Modules\Sources\Domain\PolicyTermsDiff;
use App\Modules\Sources\Domain\SourceNotSeeded;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\UnknownSource;

/**
 * Applies the policy catalog to an existing database: for a source whose
 * effective policy differs from its catalog definition, it publishes the
 * definition as the next immutable version. An unchanged policy creates no
 * version, so it is safe to run again. It never touches the kill switch, so a
 * source stays as enabled or disabled as the admin left it.
 *
 * This is how an updated catalog reaches a database that was seeded earlier,
 * because the seeder leaves an existing policy alone outside local and testing.
 */
final readonly class PublishCatalogPolicy
{
    public function __construct(
        private SourcePolicyCatalog $catalog,
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PublishSourcePolicyVersion $publish,
    ) {}

    /**
     * @throws UnknownSource When the catalog has no such source.
     * @throws SourceNotSeeded When the source is not in the database yet.
     */
    public function forSource(string $sourceCode): CatalogPublication
    {
        $definition = $this->catalog->find($sourceCode) ?? throw UnknownSource::withCode($sourceCode);

        if ($this->sources->identityOf($sourceCode) === null) {
            throw SourceNotSeeded::withCode($sourceCode);
        }

        $current = ($this->effectivePolicy)($sourceCode);
        // A revocation is the admin's decision; an updated catalog must not undo it.
        if ($current?->terms->status === SourcePolicyStatus::Revoked) {
            return new CatalogPublication($sourceCode, false, $current->version, [], true);
        }

        $changes = PolicyTermsDiff::between($current?->terms, $definition->terms);

        if ($changes === [] && $current !== null) {
            return new CatalogPublication($sourceCode, false, $current->version, []);
        }

        $published = ($this->publish)($sourceCode, $definition->terms, $current === null ? $definition->initialEffectiveFrom : null);

        return new CatalogPublication($sourceCode, true, $published->version, $changes);
    }

    /**
     * @return list<string> Every source code of the catalog.
     */
    public function sourceCodes(): array
    {
        return array_map(
            static fn (SourceDefinition $definition): string => $definition->code,
            $this->catalog->definitions(),
        );
    }
}
