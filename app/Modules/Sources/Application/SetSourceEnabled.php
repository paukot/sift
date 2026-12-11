<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\SourceCannotBeEnabled;
use App\Modules\Sources\Domain\UnknownSource;
use App\Shared\Clock\Clock;

/**
 * The kill switch. Disabling always works and takes effect on the next request
 * (the gate reads the flag fresh). Enabling needs an effective policy that
 * allows automated network access and whose review has not expired.
 */
final readonly class SetSourceEnabled
{
    public function __construct(
        private SourceRepository $sources,
        private SourcePolicyRepository $policies,
        private Clock $clock,
    ) {}

    /**
     * @throws UnknownSource
     * @throws SourceCannotBeEnabled
     */
    public function __invoke(string $sourceCode, bool $enabled): void
    {
        if ($enabled) {
            $this->assertCanBeEnabled($sourceCode);
        }

        $this->sources->setEnabled($sourceCode, $enabled);
    }

    private function assertCanBeEnabled(string $sourceCode): void
    {
        $policy = $this->policies->effectivePolicy($sourceCode);

        if ($policy === null) {
            throw SourceCannotBeEnabled::because($sourceCode, 'it has no effective policy');
        }

        if (! $policy->terms->status->allowsNetworkAccess()) {
            throw SourceCannotBeEnabled::because($sourceCode, 'its policy status is '.$policy->terms->status->value);
        }

        if (! $policy->terms->permissions->automatedAccess) {
            throw SourceCannotBeEnabled::because($sourceCode, 'its policy does not permit automated access');
        }

        if ($policy->terms->isReviewExpired($this->clock->now())) {
            throw SourceCannotBeEnabled::because($sourceCode, 'its policy review has expired');
        }
    }
}
