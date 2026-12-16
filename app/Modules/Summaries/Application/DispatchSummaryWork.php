<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Application\Contracts\SummaryCandidateReader;
use App\Modules\Summaries\Application\Contracts\SummaryJobDispatcher;
use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;

/**
 * The periodic sweep behind summaries: delete output that a source no longer
 * permits, recover interrupted work, queue new candidates and retry what is
 * due. New and changed listings are picked up here once they are in the feed,
 * so money is only spent on vacancies the user would actually look at.
 */
final readonly class DispatchSummaryWork
{
    private const STALE_AFTER_MINUTES = 10;

    public function __construct(
        private SummaryRepository $summaries,
        private SummaryAvailability $availability,
        private AiSettingsRepository $settings,
        private SummaryProviderProfile $provider,
        private SummaryCandidateReader $candidates,
        private RequestSummary $request,
        private SummaryJobDispatcher $dispatcher,
        private Clock $clock,
        private int $batchSize,
    ) {}

    /**
     * @return array{purged: int, dispatched: int}
     */
    public function __invoke(): array
    {
        $permitted = $this->availability->permittedPolicyVersions();
        $purged = 0;

        foreach ($this->summaries->sourceIdsWithJobs() as $sourceId) {
            if (! isset($permitted[$sourceId])) {
                $purged += $this->summaries->deleteForSource($sourceId);
            }
        }

        $profile = $this->provider->current();

        if (! $profile->configured || ! $this->settings->isEnabledForAnyUser()) {
            return ['purged' => $purged, 'dispatched' => 0];
        }

        $this->summaries->releaseStale($this->clock->now()->subMinutes(self::STALE_AFTER_MINUTES)->toDateTimeImmutable());

        $due = $this->summaries->duePendingIds($this->batchSize);

        foreach ($due as $jobId) {
            $this->dispatcher->dispatch($jobId);
        }

        $listingIds = $permitted === [] ? [] : $this->candidates->listingIds(
            $permitted,
            $profile->model,
            $profile->promptVersion,
            SummaryContract::SCHEMA_VERSION,
            JobStatus::hiddenByDefault(),
            $this->batchSize,
        );
        $requested = 0;

        foreach ($listingIds as $listingId) {
            if (($this->request)($listingId) === null) {
                $requested++;
            }
        }

        return ['purged' => $purged, 'dispatched' => count($due) + $requested];
    }
}
