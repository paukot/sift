<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * Narrowing the feed by technology, city, contract, employer and by what is new
 * or changed since the previous visit, on the page and in the download.
 */
class FeedFiltersTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private const OWNER_EMAIL = 'owner@sift.test';

    private const PHP = 'PHP Developer';

    private const PLATFORM = 'Platform Engineer';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.owner.email' => self::OWNER_EMAIL]);
        $this->owner = User::factory()->owner()->create(['email' => self::OWNER_EMAIL]);
        $this->actingAs($this->owner);

        $version = app(CreatePreset::class)($this->owner->tenant_id, $this->owner->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'workModes' => ['remote', 'hybrid'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listing(string $externalId, array $overrides): void
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, ...$overrides]);
    }

    /**
     * A B2B Laravel vacancy in Warsaw and an employment-contract Docker one in Kraków.
     */
    private function twoVacancies(): void
    {
        $this->listing('warsaw', ['title' => self::PHP]);
        $this->listing('krakow', [
            'title' => self::PLATFORM,
            'employerName' => 'Other Company',
            'locations' => [new ObservedLocation('city', 'Kraków', 'krakow', 'PL', false)],
            'contractCodes' => ['employment'],
            'salaries' => [],
            'technologies' => [new ObservedTechnology('php', 'PHP', 95), new ObservedTechnology('docker', 'Docker', 80)],
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function props(array $query = []): array
    {
        return $this->get(route('feed.index', $query))->assertOk()->viewData('page')['props'];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string> the titles shown, sorted
     */
    private function titles(array $query = []): array
    {
        $titles = array_column($this->props($query)['items'], 'title');
        sort($titles);

        return $titles;
    }

    public function test_every_named_technology_has_to_be_listed(): void
    {
        $this->twoVacancies();

        $this->assertSame([self::PHP, self::PLATFORM], $this->titles(['technology' => ['php']]));
        $this->assertSame([self::PLATFORM], $this->titles(['technology' => ['php', 'docker']]));
        $this->assertSame([], $this->titles(['technology' => ['laravel', 'docker']]));
    }

    public function test_any_named_city_or_contract_is_enough(): void
    {
        $this->twoVacancies();

        $this->assertSame([self::PLATFORM], $this->titles(['city' => ['krakow']]));
        $this->assertSame([self::PHP, self::PLATFORM], $this->titles(['city' => ['krakow', 'warszawa']]));
        $this->assertSame([self::PHP], $this->titles(['contract' => ['b2b']]));
        $this->assertSame([self::PHP, self::PLATFORM], $this->titles(['contract' => ['b2b', 'employment']]));
    }

    public function test_different_filters_narrow_each_other(): void
    {
        $this->twoVacancies();

        $this->assertSame([self::PLATFORM], $this->titles(['city' => ['krakow', 'warszawa'], 'contract' => ['employment'], 'technology' => ['php']]));
        $this->assertSame([], $this->titles(['city' => ['warszawa'], 'contract' => ['employment']]));
    }

    public function test_one_employer_can_be_picked_from_a_card_and_dropped_again(): void
    {
        $this->twoVacancies();
        $items = $this->props(['q' => 'e'])['items'];
        $card = $items[array_search(self::PLATFORM, array_column($items, 'title'), true)];
        $employerId = $card['employerId'];

        $this->assertSame(route('feed.index', ['q' => 'e', 'employer' => $employerId], absolute: false), $card['urls']['employer']);

        $props = $this->props(['q' => 'e', 'employer' => $employerId]);

        $this->assertSame([self::PLATFORM], array_column($props['items'], 'title'));
        $this->assertSame('Other Company', $props['filters']['employerName']);
        $this->assertSame(route('feed.index', ['q' => 'e'], absolute: false), $props['urls']['withoutEmployer']);
    }

    public function test_the_choices_come_from_the_users_own_feed_and_keep_what_is_already_picked(): void
    {
        $this->twoVacancies();

        $options = $this->props()['options'];

        $this->assertSame(['php', 'docker', 'laravel'], array_column($options['technologies'], 'value'));
        $this->assertEqualsCanonicalizing(['Krakow', 'Warszawa'], array_column($options['cities'], 'label'));
        $this->assertEqualsCanonicalizing(['b2b', 'employment'], array_column($options['contractTypes'], 'value'));
        $this->assertContains('gdansk', array_column($this->props(['city' => ['gdansk']])['options']['cities'], 'value'));
    }

    public function test_only_what_is_new_or_changed_since_the_previous_visit_can_be_asked_for(): void
    {
        $this->listing('warsaw', ['title' => self::PHP]);

        $this->assertSame([], $this->titles(['new' => '1']), 'Nothing is new on a first visit.');

        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->listing('krakow', ['title' => self::PLATFORM, 'employerName' => 'Other Company']);
        $this->listing('warsaw', ['title' => self::PHP, 'workMode' => ListingWorkMode::Remote]);

        $this->assertSame([self::PLATFORM], $this->titles(['new' => '1']));
        $this->assertSame([self::PHP], $this->titles(['changed' => '1']));
        $this->assertSame([], $this->titles(['new' => '1', 'changed' => '1']));
    }

    public function test_the_download_carries_the_same_filters(): void
    {
        $this->listing('warsaw', ['title' => self::PHP]);
        $this->titles();
        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->listing('krakow', [
            'title' => self::PLATFORM,
            'employerName' => 'Other Company',
            'locations' => [new ObservedLocation('city', 'Kraków', 'krakow', 'PL', false)],
        ]);
        $query = ['city' => ['krakow'], 'new' => '1'];
        $props = $this->props($query);

        $this->assertStringContainsString('city%5B0%5D=krakow', $props['urls']['exportJson']);

        // An hour later the download still measures from the visit the page was shown on.
        $this->clock->travelTo('2026-12-12 13:00:00');
        $rows = $this->get($props['urls']['exportJson'])->assertOk()->json();

        // The source policy decides which columns are filled, so the row is told apart by when it was seen.
        $this->assertSame(['2026-12-12T12:00:00+00:00'], array_column($rows, 'first_seen_at'));
    }

    public function test_a_rebuild_fills_the_cities_and_contracts_of_existing_rows(): void
    {
        $this->twoVacancies();
        DB::table('cluster_feed_items')->update(['cities' => '[]', 'contract_types' => '[]']);

        $this->assertSame(0, Artisan::call('feed:rebuild'));

        $rows = ClusterFeedItemRecord::query()->orderBy('title')->get(['cities', 'contract_types']);
        $this->assertSame([['warszawa'], ['krakow']], $rows->pluck('cities')->all());
        $this->assertSame([['b2b'], ['employment']], $rows->pluck('contract_types')->all());
    }

    public function test_a_filter_value_that_is_not_valid_is_rejected(): void
    {
        foreach (['technology' => ['<script>'], 'contract' => ['B2B!'], 'employer' => 'acme', 'new' => '2', 'city' => 'krakow'] as $key => $value) {
            $this->get(route('feed.index', [$key => $value]))->assertSessionHasErrors();
        }
    }
}
