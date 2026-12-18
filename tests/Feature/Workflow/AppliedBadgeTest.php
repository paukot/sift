<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * Wherever a vacancy's score is shown, the page also says whether the viewer
 * has applied to it: on the feed, on the listings table, on the listing page and
 * on the vacancy page, all from the same workflow state.
 */
class AppliedBadgeTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private const ADMIN_EMAIL = 'admin@sift.test';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.admin.email' => self::ADMIN_EMAIL]);
        $this->admin = User::factory()->admin()->create(['email' => self::ADMIN_EMAIL]);
        $this->actingAs($this->admin);

        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'workModes' => ['remote', 'hybrid'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);

        $this->record($this->newRun(), ['externalId' => 'offer-1', 'canonicalUrl' => 'https://jobs.example.test/offer-1']);
    }

    /**
     * @return array<string, array{list<string>, bool}>
     */
    public static function statusPaths(): array
    {
        return [
            'untouched' => [[], false],
            'saved' => [['saved'], false],
            'shortlisted' => [['shortlisted'], false],
            'dismissed' => [['dismissed'], false],
            'applied' => [['applied'], true],
            'interviewing' => [['applied', 'interviewing'], true],
            'offer' => [['applied', 'interviewing', 'offer'], true],
            'rejected' => [['applied', 'rejected'], true],
            'withdrawn' => [['applied', 'withdrawn'], true],
            'archived after applying' => [['applied', 'archived'], true],
            'archived without applying' => [['saved', 'archived'], false],
        ];
    }

    /**
     * @param  list<string>  $path
     */
    #[DataProvider('statusPaths')]
    public function test_every_page_that_shows_the_score_says_whether_the_viewer_has_applied(array $path, bool $applied): void
    {
        foreach ($path as $status) {
            $this->post(route('workflow.status', $this->clusterId()), ['status' => $status])->assertRedirect();
        }

        // Dismissed and archived vacancies are out of the feed unless the filter names their status.
        $feedFilter = in_array(end($path), ['dismissed', 'archived'], true) ? ['status' => [end($path)]] : [];

        $this->get(route('feed.index', $feedFilter))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 1)->where('items.0.isApplied', $applied));

        $this->get(route('listings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('listings.items', 1)->where('listings.items.0.isApplied', $applied));

        $this->get(route('listings.show', $this->listingId()))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('listing.isApplied', $applied));

        $this->get(route('clusters.show', $this->clusterId()))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('workflow.isApplied', $applied));
    }

    public function test_the_badge_shows_next_to_a_score_so_the_score_stays_on_the_same_row(): void
    {
        $this->post(route('workflow.status', $this->clusterId()), ['status' => 'applied'])->assertRedirect();

        $this->get(route('listings.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('listings.items.0.score', fn (?int $score): bool => $score !== null && $score > 0)
                ->where('listings.items.0.isApplied', true));

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.score', fn (int $score): bool => $score > 0)
                ->where('items.0.isApplied', true));
    }

    public function test_another_users_application_does_not_mark_the_vacancy_for_the_viewer(): void
    {
        UserJobStateRecord::factory()->create([
            'user_id' => User::factory()->create()->id,
            'cluster_id' => $this->clusterId(),
            'status' => 'applied',
            'applied_at' => now(),
        ]);

        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.isApplied', false));
        $this->get(route('listings.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('listings.items.0.isApplied', false));
        $this->get(route('listings.show', $this->listingId()))->assertInertia(fn (AssertableInertia $page) => $page->where('listing.isApplied', false));
    }

    private function clusterId(): string
    {
        return JobClusterRecord::query()->firstOrFail()->id;
    }

    private function listingId(): string
    {
        return SourceListing::query()->firstOrFail()->id;
    }
}
