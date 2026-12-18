<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class ListingSortingTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:30');
        $this->signInAsAdmin();
    }

    /**
     * Four listings, a to d. d has no title, employer or salary, and every other key puts a, b and c in its own order.
     */
    private function seedListings(): void
    {
        $this->listing('a', 'Alpha Board', LifecycleStatus::Removed, firstSeenDay: 3, lastSeenDay: 1, publishedDay: 5, title: 'Alpha Developer', employer: 'Charlie', salary: 1_000_000);
        $this->listing('b', 'Charlie Board', LifecycleStatus::Active, firstSeenDay: 1, lastSeenDay: 2, title: 'bravo Developer', employer: 'alpha', salary: 3_000_000);
        $this->listing('c', 'Bravo Board', LifecycleStatus::Stale, firstSeenDay: 2, lastSeenDay: 3, title: 'Charlie Developer', employer: 'Bravo', salary: 2_000_000);
        $this->listing('d', 'Delta Board', LifecycleStatus::Active, firstSeenDay: 4, lastSeenDay: 4);
    }

    /**
     * @return array<string, array{string, string, string}> sort key, ascending order, descending order
     */
    public static function sortKeys(): array
    {
        return [
            'title, ignoring case, untitled last' => ['title', 'abcd', 'cbad'],
            'source by name' => ['source', 'acbd', 'dbca'],
            'status from active to removed, ties by id' => ['status', 'bdca', 'acbd'],
            'salary, unpublished last' => ['salary', 'acbd', 'bcad'],
            'published, falling back to last seen' => ['published', 'bcda', 'adcb'],
            'last seen' => ['last_seen', 'abcd', 'dcba'],
        ];
    }

    #[DataProvider('sortKeys')]
    public function test_every_sort_key_orders_the_listings_in_both_directions(string $key, string $ascending, string $descending): void
    {
        $this->seedListings();

        $this->assertSame($ascending, $this->order(['sort' => $key, 'dir' => 'asc']));
        $this->assertSame($descending, $this->order(['sort' => $key, 'dir' => 'desc']));
    }

    public function test_the_default_is_the_newest_published_first_and_a_chosen_key_starts_ascending(): void
    {
        $this->seedListings();

        $this->assertSame('adcb', $this->order([]));
        $this->assertSame(['key' => 'published', 'direction' => 'desc'], $this->props([])['sort']);
        $this->assertSame('abcd', $this->order(['sort' => 'title']));
        $this->assertSame(['key' => 'title', 'direction' => 'asc'], $this->props(['sort' => 'title'])['sort']);
    }

    public function test_salaries_in_other_currencies_and_periods_are_grouped_instead_of_compared(): void
    {
        $this->listing('a', 'Alpha Board', salary: 1_000_000);
        $this->listing('b', 'Alpha Board', salary: 2_000_000);
        $this->listing('c', 'Alpha Board', salary: 20_000, period: SalaryPeriod::Hour);
        $this->listing('d', 'Alpha Board', salary: 9_000_000, currency: 'EUR');

        $this->assertSame('abcd', $this->order(['sort' => 'salary', 'dir' => 'asc']));
        $this->assertSame('bacd', $this->order(['sort' => 'salary', 'dir' => 'desc']));
    }

    public function test_page_links_keep_the_order_and_the_filters(): void
    {
        $previous = $this->props(['sort' => 'title', 'dir' => 'desc', 'status' => 'active', 'page' => 2])['listings']['pagination']['previousUrl'];

        $this->assertIsString($previous);
        parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);
        $this->assertEquals(['sort' => 'title', 'dir' => 'desc', 'status' => 'active', 'per_page' => '50'], $query);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidSorts(): array
    {
        return [
            'unknown key' => [['sort' => 'salary_ranges.amount_max_minor'], 'sort'],
            'injected key' => [['sort' => 'title; drop table source_listings'], 'sort'],
            'unknown direction' => [['sort' => 'title', 'dir' => 'sideways'], 'dir'],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('invalidSorts')]
    public function test_an_invalid_order_is_rejected(array $query, string $field): void
    {
        $this->get(route('listings.index', $query))->assertSessionHasErrors($field);
    }

    /**
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>
     */
    private function props(array $query): array
    {
        return $this->get(route('listings.index', $query))->assertOk()->inertiaProps();
    }

    /**
     * @param  array<string, string>  $query
     */
    private function order(array $query): string
    {
        return implode('', array_column($this->props($query)['listings']['items'], 'externalId'));
    }

    private function listing(
        string $label,
        string $sourceName,
        LifecycleStatus $status = LifecycleStatus::Active,
        int $firstSeenDay = 1,
        int $lastSeenDay = 1,
        ?int $publishedDay = null,
        ?string $title = null,
        ?string $employer = null,
        ?int $salary = null,
        SalaryPeriod $period = SalaryPeriod::Month,
        string $currency = 'PLN',
    ): void {
        $source = Source::query()->where('name', $sourceName)->first() ?? Source::factory()->create(['name' => $sourceName]);
        $employerId = $employer === null ? null : Employer::factory()->create(['canonical_name' => $employer])->id;

        $listing = SourceListing::factory()->create([
            // Fixed ids make the order of ties deterministic.
            'id' => sprintf('00000000-0000-7000-8000-0000000000%02d', ord($label) - ord('a') + 1),
            'source_id' => $source->id,
            'external_id' => $label,
            'employer_id' => $employerId,
            'lifecycle_status' => $status,
            'first_seen_at' => "2026-12-0{$firstSeenDay} 12:00:00+00",
            'last_seen_at' => "2026-12-0{$lastSeenDay} 12:00:00+00",
            'published_at' => $publishedDay === null ? null : "2026-12-0{$publishedDay} 12:00:00+00",
        ]);

        if ($title === null && $salary === null) {
            return;
        }

        $snapshot = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'employer_id' => $employerId,
            ...($title === null ? [] : ['title' => $title]),
        ]);
        $listing->forceFill(['current_snapshot_id' => $snapshot->id])->save();

        if ($salary !== null) {
            SalaryRange::factory()->create([
                'snapshot_id' => $snapshot->id,
                'amount_min_minor' => null,
                'amount_max_minor' => $salary,
                'period' => $period,
                'currency' => $currency,
            ]);
        }
    }
}
