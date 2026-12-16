<?php

namespace Tests\Feature\Summaries;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\SummaryFixtures;
use Tests\TestCase;

class SummaryPagesTest extends TestCase
{
    use RefreshDatabase;
    use SummaryFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSummaries();
        $this->actingAs($this->admin);
    }

    public function test_the_vacancy_page_offers_a_summary_then_shows_it_with_its_evidence(): void
    {
        $listing = $this->describedListing();
        $cluster = $this->clusterOf($listing->listingId);
        $generate = "/summaries/listings/{$listing->listingId}";

        $this->get(route('clusters.show', $cluster))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.ai.state', 'available')
            ->where('members.0.ai.generateUrl', $generate)
            ->where('members.0.ai.summary', null));

        $this->from(route('clusters.show', $cluster))->post($generate)->assertRedirect(route('clusters.show', $cluster))->assertSessionHas('success');

        $this->get(route('clusters.show', $cluster))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.ai.state', 'ready')
            ->where('members.0.ai.generateUrl', null)
            ->where('members.0.ai.summary.provider', 'fake')
            ->where('members.0.ai.summary.model', 'fake-gemini-1')
            ->where('members.0.ai.summary.sections.0.title', 'Responsibilities')
            ->where('members.0.ai.summary.sections.0.items.0.evidence.0', ['id' => 'paragraph:1', 'line' => 'We build billing software in Laravel.']));
    }

    public function test_the_vacancy_page_has_no_ai_panel_while_ai_is_off(): void
    {
        $listing = $this->describedListing();
        app(AiSettingsRepository::class)->setEnabled($this->admin->id, false);

        $this->get(route('clusters.show', $this->clusterOf($listing->listingId)))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('members.0.ai', null));
    }

    public function test_a_summary_disappears_from_the_page_as_soon_as_permission_is_revoked(): void
    {
        $listing = $this->describedListing();
        $this->post(route('summaries.generate', $listing->listingId));
        $this->publishPolicy(thirdPartyAi: false);

        $this->get(route('clusters.show', $this->clusterOf($listing->listingId)))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.ai.state', 'blocked')
            ->where('members.0.ai.summary', null)
            ->where('members.0.ai.generateUrl', null));
    }

    public function test_a_refused_request_says_why(): void
    {
        $listing = $this->record($this->newRun());

        $this->post(route('summaries.generate', $listing->listingId))
            ->assertSessionHas('error', 'No description is stored for this listing, so there is nothing to summarize.');
    }

    public function test_the_settings_page_reports_the_switch_usage_and_why_sources_are_refused(): void
    {
        config(['sift.ai.api_key' => 'SECRET_GEMINI_KEY']);
        $this->publishPolicy(thirdPartyAi: false);

        $response = $this->get(route('summaries.index'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Summaries/Index')
            ->where('enabled', true)
            ->where('provider.fake', true)
            ->where('usage.requests', 0)
            ->where('sources.0.refusal', 'The policy does not permit third-party AI.'));
        $this->assertStringNotContainsString('SECRET_GEMINI_KEY', (string) $response->getContent());
    }

    public function test_the_admin_can_switch_ai_off_and_on(): void
    {
        $this->put(route('summaries.settings.update'), ['enabled' => false])->assertRedirect(route('summaries.index'));
        $this->assertFalse(app(AiSettingsRepository::class)->isEnabled($this->admin->id));

        $this->put(route('summaries.settings.update'), ['enabled' => true])->assertRedirect(route('summaries.index'));
        $this->assertTrue(app(AiSettingsRepository::class)->isEnabled($this->admin->id));
    }

    public function test_the_switch_needs_a_boolean(): void
    {
        $this->put(route('summaries.settings.update'), ['enabled' => 'sometimes'])->assertSessionHasErrors('enabled');
    }

    public function test_guests_are_redirected_and_a_member_has_their_own_switch(): void
    {
        $listing = $this->describedListing();
        auth()->logout();

        $this->get(route('summaries.index'))->assertRedirect(route('login'));
        $this->post(route('summaries.generate', $listing->listingId))->assertRedirect(route('login'));

        $member = User::factory()->create();
        $this->actingAs($member);
        $this->get(route('summaries.index'))->assertOk();
        $this->put(route('summaries.settings.update'), ['enabled' => false])->assertSessionHas('success');
        $this->assertDatabaseHas('ai_settings', ['user_id' => $member->id, 'enabled' => false]);
        $this->assertSame([], $this->fakeProvider()->requestedHashes());
    }

    public function test_without_gemini_the_summary_is_the_start_of_the_description(): void
    {
        $this->publishPolicy(thirdPartyAi: false, displayDescription: true);
        config(['sift.fakes.gemini' => false, 'sift.ai.api_key' => null]);
        app(AiSettingsRepository::class)->setEnabled($this->admin->id, false);
        $words = implode(' ', array_map(static fn (int $number): string => "word{$number}", range(1, 70)));
        $listing = $this->describedListing(['description' => "Latency <100ms.\n\n{$words}"]);

        $this->get(route('clusters.show', $this->clusterOf($listing->listingId)))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.ai.state', 'excerpt')
            ->where('members.0.ai.excerpt', 'Latency <100ms. '.implode(' ', array_slice(explode(' ', $words), 0, 58)).'...')
            ->where('members.0.ai.generateUrl', null)
            ->where('members.0.ai.summary', null));
        $this->assertSame([], $this->fakeProvider()->requestedHashes());
    }

    public function test_without_gemini_a_short_description_is_shown_whole(): void
    {
        $this->publishPolicy(thirdPartyAi: false, displayDescription: true);
        config(['sift.fakes.gemini' => false, 'sift.ai.api_key' => null]);
        $listing = $this->describedListing(['description' => 'We build billing software.']);

        $this->get(route('clusters.show', $this->clusterOf($listing->listingId)))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('members.0.ai.excerpt', 'We build billing software.'));
    }

    public function test_without_gemini_nothing_is_shown_when_the_policy_forbids_showing_the_description(): void
    {
        $listing = $this->describedListing();
        config(['sift.fakes.gemini' => false, 'sift.ai.api_key' => null]);

        $this->get(route('clusters.show', $this->clusterOf($listing->listingId)))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('members.0.ai', null));
    }

    private function clusterOf(string $listingId): string
    {
        return JobClusterMemberRecord::query()->where('source_listing_id', $listingId)->sole()->cluster_id;
    }
}
