<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Domain\SourcePolicy;

/**
 * Query: the effective (open) policy version of a source, read fresh each time
 * so a kill switch or a new version applies to the very next request.
 */
final readonly class GetEffectivePolicy
{
    public function __construct(private SourcePolicyRepository $policies) {}

    public function __invoke(string $sourceCode): ?SourcePolicy
    {
        return $this->policies->effectivePolicy($sourceCode);
    }
}
