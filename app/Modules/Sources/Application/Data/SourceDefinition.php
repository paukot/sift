<?php

namespace App\Modules\Sources\Application\Data;

use App\Modules\Sources\Domain\SourcePolicyTerms;
use DateTimeImmutable;

/**
 * A source as the policy catalog declares it: its identity, whether it starts
 * enabled and the policy terms its next version should carry.
 */
final readonly class SourceDefinition
{
    public function __construct(
        public string $code,
        public string $name,
        public string $baseUrl,
        /** Initial value of the kill switch for a source that does not exist yet; never applied to an existing one. */
        public bool $enabled,
        /** When the very first version of the policy takes effect. */
        public DateTimeImmutable $initialEffectiveFrom,
        public SourcePolicyTerms $terms,
    ) {}
}
