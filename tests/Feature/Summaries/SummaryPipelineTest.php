<?php

namespace Tests\Feature\Summaries;

use App\Modules\Listings\Application\PurgeListingText;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Application\Contracts\AiUsageLedger;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\GateSummary;
use App\Modules\Summaries\Application\RequestSummary;
use App\Modules\Summaries\Domain\SummaryBlocker;
use App\Modules\Summaries\Domain\SummaryJobStatus;
use App\Modules\Summaries\Infrastructure\Jobs\GenerateSummaryJob;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryJobRecord;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\Support\SummaryFixtures;
use Tests\TestCase;

class SummaryPipelineTest extends TestCase
{
    use RefreshDatabase;
    use SummaryFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSummaries();
    }

    public function test_a_permitted_listing_gets_one_validated_summary_and_its_usage_is_counted(): void
    {
        $listing = $this->describedListing();

        $this->assertNull($this->request($listing->listingId));
        $this->assertNull($this->request($listing->listingId));

        $job = $this->onlyJob();
        $this->assertSame(SummaryJobStatus::Succeeded, $job->status);
        $this->assertSame($listing->snapshotId, $job->snapshot_id);
        $this->assertStringStartsWith('Fake summary', AiSummaryRecord::query()->sole()->output['summary']);
        $this->assertCount(1, $this->fakeProvider()->requestedHashes());
        $usage = app(AiUsageLedger::class)->usageOn($this->clock->now()->toDateTimeImmutable());
        $this->assertSame([1, 40], [$usage->requests, $usage->outputTokens]);
    }

    public function test_the_input_holds_labeled_source_facts_and_no_contact_details(): void
    {
        $listing = $this->describedListing();

        $text = app(GateSummary::class)($listing->listingId)->request?->text();

        $this->assertNotNull($text);
        $this->assertStringContainsString('[title:1] Senior PHP Developer', $text);
        $this->assertStringContainsString('[paragraph:1] We build billing software in Laravel.', $text);
        $this->assertStringContainsString('[salary:1] B2B:', $text);

        foreach (['Kowalski', 'jan.kowalski', '600 700 800', 'acme.test/team', 'paragraph:3'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
    }

    public function test_nothing_is_queued_or_sent_while_the_user_has_ai_off(): void
    {
        $listing = $this->describedListing();
        app(AiSettingsRepository::class)->setEnabled($this->owner->id, false);

        $this->assertSame(SummaryBlocker::UserDisabled, $this->request($listing->listingId));
        $this->assertNothingWasSent();
    }

    public function test_permission_to_store_a_description_does_not_permit_ai(): void
    {
        $listing = $this->describedListing();
        $this->publishPolicy(thirdPartyAi: false);

        $this->assertSame(SummaryBlocker::SourceNotPermitted, $this->request($listing->listingId));
        $this->assertNothingWasSent();
    }

    public function test_an_ai_permission_without_description_storage_sends_nothing(): void
    {
        $listing = $this->describedListing();
        $this->publishPolicy(thirdPartyAi: true, storeDescription: false);

        $this->assertSame(SummaryBlocker::SourceNotPermitted, $this->request($listing->listingId));
        $this->assertNothingWasSent();
    }

    public function test_a_listing_without_a_stored_description_has_nothing_to_summarize(): void
    {
        $listing = $this->record($this->newRun());

        $this->assertSame(SummaryBlocker::NoDescription, $this->request($listing->listingId));
        $this->assertNothingWasSent();
    }

    public function test_permission_revoked_while_the_job_waits_stops_the_call(): void
    {
        Queue::fake();
        $listing = $this->describedListing();
        $this->request($listing->listingId);
        $jobId = $this->onlyJob()->id;
        $this->publishPolicy(thirdPartyAi: false);

        $this->runJob($jobId);

        $this->assertNothingWasSent();
    }

    public function test_a_new_snapshot_with_the_same_input_reuses_the_answer_without_a_call(): void
    {
        $listing = $this->describedListing();
        $this->request($listing->listingId);

        // The expiry date is tracked content but is never sent to the provider.
        $changed = $this->describedListing(['expiresAt' => $this->clock->now()->addMonth()->toDateTimeImmutable()]);
        $this->assertNotSame($listing->snapshotId, $changed->snapshotId);
        $this->assertNotNull(AiSummaryRecord::query()->where('snapshot_id', $listing->snapshotId)->sole()->invalidated_at);

        $this->request($listing->listingId);

        $this->assertCount(1, $this->fakeProvider()->requestedHashes());
        $current = app(SummaryRepository::class)->summariesForSnapshots([(string) $changed->snapshotId]);
        $this->assertCount(1, $current);
    }

    public function test_a_changed_description_is_summarized_again(): void
    {
        $listing = $this->describedListing();
        $this->request($listing->listingId);
        $changed = $this->describedListing(['description' => 'We now build logistics software.']);

        $this->assertSame([], app(SummaryRepository::class)->summariesForSnapshots([(string) $changed->snapshotId]));
        $this->request($listing->listingId);

        $this->assertCount(2, $this->fakeProvider()->requestedHashes());
    }

    public function test_an_invalid_answer_is_discarded_and_only_an_explicit_request_tries_again(): void
    {
        $listing = $this->describedListing();
        $this->fakeProvider()->answerNextWith('{"summary":"Trust me"}');

        $this->request($listing->listingId);
        $this->request($listing->listingId);

        $this->assertSame([SummaryJobStatus::Failed, 'invalid_output'], [$this->onlyJob()->status, $this->onlyJob()->error_code]);
        $this->assertSame(0, AiSummaryRecord::query()->count());
        $this->assertCount(1, $this->fakeProvider()->requestedHashes());

        app(RequestSummary::class)($listing->listingId, retryFailed: true);

        $this->assertSame(SummaryJobStatus::Succeeded, $this->onlyJob()->status);
    }

    public function test_a_retryable_failure_waits_and_gives_up_after_the_attempt_limit(): void
    {
        config(['sift.ai.max_attempts' => 2]);
        $listing = $this->describedListing();
        $this->fakeProvider()->failNextCalls(2);

        $this->request($listing->listingId);
        $job = $this->onlyJob();
        $this->assertSame([SummaryJobStatus::Pending, 1], [$job->status, $job->attempts]);
        $this->assertNotNull($job->not_before);

        $this->sweep();
        $this->assertCount(1, $this->fakeProvider()->requestedHashes(), 'Nothing is retried before it is due.');

        $this->clock->travelTo($this->clock->now()->addSeconds(61));
        $this->sweep();

        $this->assertSame([SummaryJobStatus::Failed, 'provider_unavailable'], [$this->onlyJob()->status, $this->onlyJob()->error_code]);
    }

    public function test_a_spent_budget_defers_the_work_to_the_next_day_without_a_call(): void
    {
        config(['sift.ai.budget.requests_per_day' => 0]);
        $listing = $this->describedListing();

        $this->request($listing->listingId);

        $job = $this->onlyJob();
        $this->assertSame([SummaryJobStatus::Pending, 'budget_exhausted', 0], [$job->status, $job->error_code, $job->attempts]);
        $this->assertSame('2026-12-12 00:00:00', $job->not_before?->format('Y-m-d H:i:s'));
        $this->assertSame([], $this->fakeProvider()->requestedHashes());
    }

    public function test_the_estimated_cost_limit_blocks_a_call_that_could_exceed_it(): void
    {
        // One output allowance at 1 USD per million tokens costs 4096 micro-dollars.
        config(['sift.ai.price.output_micro_usd_per_million_tokens' => 1_000_000, 'sift.ai.budget.cost_micro_usd_per_day' => 4_000]);
        $listing = $this->describedListing();

        $this->request($listing->listingId);

        $this->assertSame('budget_exhausted', $this->onlyJob()->error_code);
        $this->assertSame([], $this->fakeProvider()->requestedHashes());
    }

    public function test_a_duplicate_delivery_of_a_finished_job_does_nothing(): void
    {
        $listing = $this->describedListing();
        $this->request($listing->listingId);

        $this->runJob($this->onlyJob()->id);

        $this->assertCount(1, $this->fakeProvider()->requestedHashes());
    }

    public function test_the_sweep_deletes_summaries_a_source_no_longer_permits(): void
    {
        $listing = $this->describedListing();
        $this->request($listing->listingId);
        $this->publishPolicy(thirdPartyAi: false);

        $this->sweep();

        $this->assertSame(0, AiSummaryJobRecord::query()->count());
        $this->assertSame(0, AiSummaryRecord::query()->count());
    }

    public function test_purging_source_text_deletes_what_was_derived_from_it(): void
    {
        $listing = $this->describedListing();
        $this->request($listing->listingId);

        app(PurgeListingText::class)($this->source->id);

        $this->assertSame(0, AiSummaryJobRecord::query()->count());
        $this->assertSame(0, AiSummaryRecord::query()->count());
    }

    private function request(string $listingId): ?SummaryBlocker
    {
        return app(RequestSummary::class)($listingId);
    }

    private function runJob(string $jobId): void
    {
        app()->call([new GenerateSummaryJob($jobId), 'handle']);
    }

    private function sweep(): void
    {
        $this->assertSame(0, Artisan::call('summaries:dispatch'));
    }

    private function assertNothingWasSent(): void
    {
        $this->assertSame([], $this->fakeProvider()->requestedHashes());
        $this->assertSame(0, AiSummaryJobRecord::query()->count());
    }
}
