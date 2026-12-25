<?php

namespace Tests\Feature\Matching;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The feed's reading pane: the vacancy named in the URL, with what the preset
 * knows of its stack and what the company has going on.
 */
class ReadingPaneTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->user = User::factory()->create();
        $version = app(CreatePreset::class)($this->user->tenant_id, $this->user->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function vacancy(string $externalId, array $overrides = []): string
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, 'title' => 'PHP Developer '.$externalId, ...$overrides]);

        return JobClusterMemberRecord::query()
            ->where('source_listing_id', SourceListing::query()->where('external_id', $externalId)->sole()->id)
            ->sole()->cluster_id;
    }

    /**
     * @return array<string, mixed>
     */
    private function reading(string $clusterId): array
    {
        $reading = $this->get(route('feed.index', ['open' => $clusterId]))->assertOk()->inertiaProps('reading');
        $this->assertIsArray($reading);

        return $reading;
    }

    public function test_the_feed_opens_the_vacancy_its_url_names_and_none_without_one(): void
    {
        $cluster = $this->vacancy('one');

        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('reading', null));

        $this->get(route('feed.index', ['open' => $cluster, 'min_score' => '1']))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)
            ->where('reading.cluster.id', $cluster)
            ->where('reading.members.0.externalUrl', 'https://jobs.example.test/one')
            ->missing('reading.explanations')
            ->where('reading.urls.feed', fn (string $url): bool => str_contains($url, 'open='.$cluster) && str_contains($url, 'min_score=1'))
            ->where('urls.exportCsv', fn (string $url): bool => ! str_contains($url, 'open=')));
    }

    public function test_opening_another_vacancy_loads_that_vacancy_and_not_the_list_again(): void
    {
        $this->vacancy('one');
        $second = $this->vacancy('two');

        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page);

        $response = $this->get(route('feed.index', ['open' => $second]), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()) ?? '',
            'X-Inertia-Partial-Component' => 'Feed/Index',
            'X-Inertia-Partial-Data' => 'reading',
        ])->assertOk();

        $response->assertJsonPath('props.reading.cluster.id', $second)->assertJsonMissingPath('props.items');
    }

    public function test_a_vacancy_that_does_not_exist_leaves_the_pane_empty_and_a_malformed_one_is_refused(): void
    {
        $this->get(route('feed.index', ['open' => '01a00000-0000-7000-8000-000000000000']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reading', null));

        $this->get(route('feed.index', ['open' => 'nope']))->assertSessionHasErrors('open');
    }

    public function test_the_required_skills_are_split_by_what_the_preset_names(): void
    {
        $cluster = $this->vacancy('one', ['technologies' => [
            new ObservedTechnology('php', 'PHP', 95, requirement: TermRequirement::Required),
            new ObservedTechnology('laravel', 'Laravel', 95, requirement: TermRequirement::Required),
            new ObservedTechnology('docker', 'Docker', 95, requirement: TermRequirement::Required),
        ]]);

        $this->assertSame(['presetName' => 'PHP backend', 'known' => ['Laravel', 'PHP'], 'missing' => ['Docker']], $this->reading($cluster)['skillFit']);
    }

    public function test_it_describes_the_company_across_its_legal_forms(): void
    {
        $this->vacancy('earlier', ['title' => 'PHP Developer', 'employerName' => 'Rublon', 'publishedAt' => new DateTimeImmutable('2026-10-01 08:00:00+00:00')]);
        $other = $this->vacancy('other', ['title' => 'Laravel Developer', 'employerName' => 'RUBLON']);
        $this->vacancy('elsewhere', ['employerName' => 'Rublon Polska']);
        $cluster = $this->vacancy('open', ['title' => 'PHP Developer', 'employerName' => 'Rublon sp. z o.o.']);
        $this->post(route('workflow.status', $other), ['status' => 'applied', 'applied_on' => '2026-12-05'])->assertSessionHasNoErrors();
        $this->post(route('applications.store'), ['company' => 'Rublon S.A.', 'title' => 'QA Engineer', 'applied_on' => '2026-11-20', 'status' => 'rejected'])->assertSessionHasNoErrors();

        $company = $this->reading($cluster)['company'];

        $this->assertSame(2, $company['openCount']);
        $this->assertEqualsCanonicalizing(['PHP Developer', 'Laravel Developer'], array_column($company['openVacancies'], 'title'));
        $this->assertSame(2, $company['timesPosted']);
        $this->assertSame('2026-10-01T08:00:00Z', $company['firstPostedAt']);
        $this->assertSame([['Laravel Developer', '2026-12-05', 'applied'], ['QA Engineer', '2026-11-20', 'rejected']], array_map(
            static fn (array $application): array => [$application['title'], $application['on'], $application['status']],
            $company['applications'],
        ));
    }

    public function test_the_company_shows_nobody_elses_applications(): void
    {
        $other = $this->vacancy('other', ['title' => 'Laravel Developer']);
        $cluster = $this->vacancy('open');
        $this->actingAs(User::factory()->create());
        $this->post(route('workflow.status', $other), ['status' => 'applied']);
        $this->post(route('applications.store'), ['company' => 'Acme', 'title' => 'QA Engineer', 'applied_on' => '2026-11-20', 'status' => 'applied']);
        $this->assertDatabaseCount('user_external_applications', 1);

        $this->actingAs($this->user);

        $this->assertSame([], $this->reading($cluster)['company']['applications']);
    }
}
