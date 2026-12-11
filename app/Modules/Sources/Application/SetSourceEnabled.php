<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Domain\SourceCannotBeEnabled;
use App\Modules\Sources\Domain\SourcePolicy;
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
        $reason = $this->refusalReason($this->policies->effectivePolicy($sourceCode));

        if ($reason !== null) {
            throw SourceCannotBeEnabled::because($sourceCode, $reason);
        }
    }

    /**
     * Why a source with this effective policy cannot be enabled, or null when
     * it can. Read-only, so screens can explain a disabled button with the
     * same rule the kill switch enforces.
     */
    public function refusalReason(?SourcePolicy $policy): ?string
    {
        if ($policy === null) {
            return 'it has no effective policy';
        }

        if (! $policy->terms->status->allowsNetworkAccess()) {
            return 'its policy status is '.$policy->terms->status->value;
        }

        if (! $policy->terms->permissions->automatedAccess) {
            return 'its policy does not permit automated access';
        }

        if ($policy->terms->isReviewExpired($this->clock->now())) {
            return 'its policy review has expired';
        }

        return null;
    }
}
