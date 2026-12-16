<?php

namespace App\Modules\Operations\Application;

use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;

/**
 * Explains why the admin may not enable or manually run a source. It applies
 * the same rules as the kill switch and the policy gate, so a disabled button
 * and a refused request always give the same reason.
 */
final readonly class SourceActionGuard
{
    public function __construct(
        private SetSourceEnabled $setSourceEnabled,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
    ) {}

    /**
     * Null when the source is already enabled or may be enabled now.
     */
    public function enableBlockedReason(SourceOverview $source): ?string
    {
        if ($source->enabled) {
            return null;
        }

        $reason = $this->setSourceEnabled->refusalReason($source->policy);

        return $reason === null ? null : ucfirst($reason).'.';
    }

    /**
     * Null when the admin may start a poll of the source. The polling window
     * does not count: a run the admin asks for ignores it.
     */
    public function runBlockedReason(SourceOverview $source): ?string
    {
        if ($source->policy === null) {
            return 'The source has no effective policy.';
        }

        $decision = $this->gate->evaluateSource($source->policy, ignorePollingWindow: true);

        if ($decision->isDenied()) {
            return $decision->detail ?? 'The source policy does not allow polling.';
        }

        if (! $this->adapters->has($source->code)) {
            return 'No adapter is registered for this source.';
        }

        return null;
    }
}
