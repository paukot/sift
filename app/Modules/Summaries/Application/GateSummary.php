<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Data\SummarySubject;
use App\Modules\Summaries\Domain\SummaryBlocker;

/**
 * The single answer to "may this listing be sent to the AI provider now, and as
 * what?". It runs when work is requested and again immediately before the call,
 * because a policy or setting can change while a job waits.
 */
final readonly class GateSummary
{
    public function __construct(
        private AiSettingsRepository $settings,
        private SummaryProviderProfile $provider,
        private SummaryAvailability $availability,
        private ListingDetailQuery $listings,
        private BuildSummaryInput $input,
        private string $language,
    ) {}

    public function __invoke(string $listingId): SummarySubject
    {
        if (! $this->settings->isEnabledForAnyUser()) {
            return SummarySubject::blocked($listingId, SummaryBlocker::UserDisabled);
        }

        if (! $this->provider->current()->configured) {
            return SummarySubject::blocked($listingId, SummaryBlocker::ProviderNotConfigured);
        }

        $listing = $this->listings->find($listingId);
        $snapshot = $listing?->currentSnapshot;

        if ($listing === null || $snapshot === null || $listing->lifecycleStatus === LifecycleStatus::Removed) {
            return SummarySubject::blocked($listingId, SummaryBlocker::SnapshotOutdated);
        }

        $policy = ($this->availability->sourcesById()[$listing->sourceId] ?? null)?->policy;

        if ($policy === null || ! $this->availability->permits($policy)) {
            return SummarySubject::blocked($listingId, SummaryBlocker::SourceNotPermitted, $snapshot->id);
        }

        $request = ($this->input)($listing, $policy->terms->permissions, $policy->version, $this->language);

        return $request === null
            ? SummarySubject::blocked($listingId, SummaryBlocker::NoDescription, $snapshot->id)
            : SummarySubject::permitted($listingId, $snapshot->id, $request);
    }
}
