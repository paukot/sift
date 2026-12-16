<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Summaries\Application\Contracts\SummaryJobDispatcher;
use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\Data\NewSummaryJob;
use App\Modules\Summaries\Domain\SummaryBlocker;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Domain\SummaryJobStatus;

/**
 * Records the work of summarizing a listing and queues it. Asking twice for the
 * same input under the same release returns the same work item, so it never
 * pays twice.
 */
final readonly class RequestSummary
{
    public function __construct(
        private GateSummary $gate,
        private SummaryProviderProfile $provider,
        private SummaryRepository $summaries,
        private SummaryJobDispatcher $dispatcher,
    ) {}

    /**
     * @param  bool  $retryFailed  only an explicit request by the user reopens a failed item
     * @return SummaryBlocker|null why nothing was queued, or null when the item exists
     */
    public function __invoke(string $listingId, bool $retryFailed = false): ?SummaryBlocker
    {
        $subject = ($this->gate)($listingId);

        if ($subject->request === null || $subject->snapshotId === null) {
            return $subject->blocker;
        }

        $request = $subject->request;
        $profile = $this->provider->current();
        $job = $this->summaries->findOrCreate(new NewSummaryJob(
            listingId: $listingId,
            snapshotId: $subject->snapshotId,
            provider: $profile->provider,
            model: $profile->model,
            promptVersion: $profile->promptVersion,
            schemaVersion: SummaryContract::SCHEMA_VERSION,
            policyVersion: $request->sourcePolicyVersion,
            language: $request->language,
            inputHash: $request->inputHash(),
            cacheKey: hash('sha256', implode("\n", [
                $profile->provider, $profile->model, $profile->promptVersion,
                SummaryContract::SCHEMA_VERSION, $request->sourcePolicyVersion, $request->inputHash(),
            ])),
        ));

        if ($job->status === SummaryJobStatus::Failed && $retryFailed) {
            $this->summaries->reopen($job->id);
        } elseif ($job->status !== SummaryJobStatus::Pending) {
            return null;
        }

        $this->dispatcher->dispatch($job->id);

        return null;
    }
}
