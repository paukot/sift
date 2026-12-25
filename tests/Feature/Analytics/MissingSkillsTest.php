<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\RecordsListings;
use Tests\TestCase;

final class MissingSkillsTest extends TestCase
{
    use RecordsListings;
    use RefreshDatabase;

    private User $user;

    private string $presetId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.admin.email' => 'admin@sift.test']);
        $this->user = User::factory()->admin()->create(['email' => 'admin@sift.test']);
        $this->presetId = $this->presetOf($this->user);
        $this->actingAs($this->user);
    }

    public function test_it_counts_the_open_jobs_that_require_a_skill_the_preset_does_not_name(): void
    {
        $this->job('one', ['mysql', 'docker']);
        $this->job('two', ['mysql', 'laravel']);
        $this->job('three', []);

        $this->assertSame([[
            'presetName' => 'PHP backend',
            'jobs' => 3,
            'skills' => [
                ['name' => 'MySQL', 'jobs' => 2, 'addUrl' => route('presets.versions.create', [$this->presetId, 'skill' => 'mysql'], absolute: false)],
                ['name' => 'Docker', 'jobs' => 1, 'addUrl' => route('presets.versions.create', [$this->presetId, 'skill' => 'docker'], absolute: false)],
            ],
        ]], $this->missingSkills());
    }

    public function test_postings_of_one_job_count_once_and_jobs_out_of_the_feed_do_not_count(): void
    {
        $in = static fn (string $city): array => ['title' => 'PHP Developer', 'locations' => [new ObservedLocation('city', $city, mb_strtolower($city), 'PL', false)]];
        $this->job('warszawa', ['mysql'], $in('Warszawa'));
        $this->job('gdynia', ['mysql'], $in('Gdynia'));
        $dismissed = $this->job('dismissed', ['mysql']);
        $this->job('blocked', ['mysql'], ['employerName' => 'Blocked Ltd']);
        $this->post(route('workflow.status', $dismissed), ['status' => 'dismissed'])->assertSessionHasNoErrors();
        $this->post(route('settings.blocked-companies.store'), ['name' => 'Blocked Ltd'])->assertSessionHasNoErrors();

        $this->assertSame(4, ClusterFeedItemRecord::query()->count());
        $this->assertSame([[1, ['MySQL' => 1]]], array_map(
            static fn (array $preset): array => [$preset['jobs'], array_column($preset['skills'], 'jobs', 'name')],
            $this->missingSkills(),
        ));
    }

    public function test_it_belongs_to_its_user_and_to_the_skills_dashboard_only(): void
    {
        $this->job('one', ['mysql']);

        $this->assertNull($this->get(route('analytics.index', ['section' => 'salary']))->assertOk()->inertiaProps('missingSkills'));

        $this->actingAs(User::factory()->create(['email' => 'member@sift.test']));
        $this->assertSame([], $this->missingSkills());
    }

    private function presetOf(User $user): string
    {
        $version = app(CreatePreset::class)($user->tenant_id, $user->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);

        return $version->presetId;
    }

    /**
     * @param  list<string>  $required  besides PHP
     * @param  array<string, mixed>  $overrides
     */
    private function job(string $externalId, array $required, array $overrides = []): string
    {
        $listing = $this->record($this->newRun(), [
            'externalId' => $externalId,
            'canonicalUrl' => 'https://jobs.example.test/'.$externalId,
            'title' => 'PHP Developer '.$externalId,
            'technologies' => array_map(
                static fn (string $code): ObservedTechnology => new ObservedTechnology($code, $code, 95, requirement: TermRequirement::Required),
                ['php', ...$required],
            ),
            ...$overrides,
        ]);

        return ClusterFeedItemRecord::query()->where('representative_listing_id', $listing->listingId)->sole()->cluster_id;
    }

    /**
     * @return list<array{presetName: string, jobs: int, skills: list<array{name: string, jobs: int, addUrl: string}>}>
     */
    private function missingSkills(): array
    {
        return $this->get(route('analytics.index', ['section' => 'demand']))->assertOk()->inertiaProps('missingSkills');
    }
}
