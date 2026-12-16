<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\Data\ListingSummaryView;
use App\Modules\Summaries\Application\Data\SummarySubject;
use App\Modules\Summaries\Domain\SummaryBlocker;
use App\Modules\Summaries\Domain\SummaryJobStatus;
use Illuminate\Support\Str;

/**
 * What a vacancy page may show as the summary of each of its listings. An AI
 * summary is shown only while the listing still passes the gate, so a revoked
 * permission hides it at once, before the sweep deletes it.
 *
 * While Gemini is not set up the summary is the start of the description
 * itself. Nothing is sent or stored, so the AI switch does not apply; the
 * source policy still has to allow showing the description.
 */
final readonly class ViewListingSummaries
{
    private const EXCERPT_WORDS = 60;

    public function __construct(
        private AiSettingsRepository $settings,
        private GateSummary $gate,
        private SummaryRepository $summaries,
        private SummaryProviderProfile $provider,
        private SummaryAvailability $availability,
        private ListingDetailQuery $listings,
    ) {}

    /**
     * @param  list<string>  $listingIds
     * @return array<string, ListingSummaryView> by listing id; empty while the user has AI off.
     *                                           Without Gemini, the listings with a description to show.
     */
    public function __invoke(string $userId, array $listingIds): array
    {
        if (! $this->provider->current()->configured) {
            return $this->excerpts($listingIds);
        }

        if (! $this->settings->isEnabled($userId)) {
            return [];
        }

        $subjects = [];

        foreach ($listingIds as $listingId) {
            $subjects[$listingId] = ($this->gate)($listingId);
        }

        $snapshotIds = array_values(array_filter(array_map(static fn (SummarySubject $subject): ?string => $subject->snapshotId, $subjects)));
        $stored = $this->summaries->summariesForSnapshots($snapshotIds);
        $jobs = $this->summaries->jobsForSnapshots($snapshotIds);
        $views = [];

        foreach ($subjects as $listingId => $subject) {
            $views[$listingId] = $this->view($subject, $stored[$subject->snapshotId ?? ''] ?? null, $jobs[$subject->snapshotId ?? ''] ?? null);
        }

        return $views;
    }

    /**
     * @param  list<string>  $listingIds
     * @return array<string, ListingSummaryView>
     */
    private function excerpts(array $listingIds): array
    {
        $sources = $this->availability->sourcesById();
        $views = [];

        foreach ($listingIds as $listingId) {
            $listing = $this->listings->find($listingId);
            $description = Str::squish($listing?->currentSnapshot->description ?? '');
            $policy = $listing === null ? null : ($sources[$listing->sourceId] ?? null)?->policy;

            if ($description === '' || $policy?->terms->permissions->displayDescriptionLocally !== true) {
                continue;
            }

            // Cut by words: Str::limit() with preserved words strips "<...", which job ads use as "less than".
            $views[$listingId] = new ListingSummaryView(ListingSummaryView::EXCERPT, excerpt: Str::words($description, self::EXCERPT_WORDS, '...'));
        }

        return $views;
    }

    private function view(SummarySubject $subject, ?Data\StoredSummary $summary, ?Data\SummaryJob $job): ListingSummaryView
    {
        if ($subject->request === null) {
            $blocker = $subject->blocker ?? SummaryBlocker::SnapshotOutdated;

            return new ListingSummaryView(ListingSummaryView::BLOCKED, $blocker->message());
        }

        if ($summary !== null) {
            $lines = [];

            if ($summary->inputHash === $subject->request->inputHash()) {
                foreach ($subject->request->segments as $segment) {
                    $lines[$segment->id] = $segment->text;
                }
            }

            return new ListingSummaryView(ListingSummaryView::READY, summary: $summary, evidenceLines: $lines);
        }

        return match ($job?->status) {
            SummaryJobStatus::Pending, SummaryJobStatus::Running => new ListingSummaryView(
                ListingSummaryView::PENDING,
                match ($job->errorCode) {
                    'budget_exhausted' => 'Waiting for tomorrow’s AI budget.',
                    'provider_unavailable' => 'The AI provider was unavailable; it will be tried again.',
                    default => 'Queued. Reload in a moment.',
                },
            ),
            SummaryJobStatus::Failed => new ListingSummaryView(
                ListingSummaryView::FAILED,
                $job->errorCode === 'invalid_output'
                    ? 'The AI answer did not pass validation, so it was discarded.'
                    : 'The AI provider could not produce a summary.',
            ),
            default => new ListingSummaryView(ListingSummaryView::AVAILABLE),
        };
    }
}
