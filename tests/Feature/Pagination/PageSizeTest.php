<?php

namespace Tests\Feature\Pagination;

use App\Models\User;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Workflow\Infrastructure\Models\ExternalApplicationRecord;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OperatesSources;
use Tests\TestCase;

/**
 * Every paginated list takes its rows per page from the same allow-list, keeps
 * the choice in the address and rejects a size outside the list.
 */
class PageSizeTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:30');
        $this->seedSources();
        $this->admin = $this->signInAsAdmin();
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function paginatedPages(): array
    {
        return [
            'listings' => ['listings.index', [], 'listings.pagination'],
            'quarantine' => ['operations.quarantine.index', [], 'records.pagination'],
            'feed' => ['feed.index', [], 'pagination'],
            'duplicates' => ['duplicates.index', [], 'pagination'],
            'applications' => ['applications.index', [], 'pagination'],
            'notifications' => ['notifications.index', [], 'outboxPagination'],
            'run history' => ['operations.sources.show', ['sourceCode' => 'fake_source'], 'runs.pagination'],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('paginatedPages')]
    public function test_a_size_outside_the_allow_list_is_a_validation_error_on_every_paginated_page(string $route, array $parameters, string $prop): void
    {
        foreach ([0, 7, 101, 1000, 'many'] as $size) {
            $this->get(route($route, [...$parameters, 'per_page' => $size]))->assertSessionHasErrors('per_page');
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('paginatedPages')]
    public function test_every_allowed_size_is_applied_and_offered_by_every_paginated_page(string $route, array $parameters, string $prop): void
    {
        foreach (PageSize::OPTIONS as $size) {
            $sizes = $this->get(route($route, [...$parameters, 'per_page' => $size]))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where("{$prop}.perPage", $size))
                ->inertiaProps();

            foreach (explode('.', $prop) as $key) {
                $sizes = $sizes[$key];
            }

            $this->assertSame(PageSize::OPTIONS, array_column($sizes['sizes'], 'value'));

            foreach ($sizes['sizes'] as $choice) {
                parse_str((string) parse_url($choice['url'], PHP_URL_QUERY), $query);

                $this->assertSame((string) $choice['value'], $query['per_page']);
                $this->assertArrayNotHasKey('page', $query);
                $this->assertArrayNotHasKey('cursor', $query);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('paginatedPages')]
    public function test_a_page_without_a_size_uses_a_size_from_the_allow_list(string $route, array $parameters, string $prop): void
    {
        $this->get(route($route, $parameters))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where("{$prop}.perPage", fn (int $size): bool => in_array($size, PageSize::OPTIONS, true)));
    }

    public function test_listings_are_paged_by_the_chosen_size_with_a_total_and_keep_filters_and_sorting_on_every_link(): void
    {
        $source = Source::query()->where('code', 'fake_source')->firstOrFail();
        SourceListing::factory()->count(23)->create(['source_id' => $source->id, 'lifecycle_status' => 'active']);

        $first = $this->get(route('listings.index', ['status' => 'active', 'sort' => 'title', 'dir' => 'asc', 'per_page' => 10]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('listings.items', 10)
                ->where('listings.pagination.total', 23)
                ->where('listings.pagination.from', 1)
                ->where('listings.pagination.to', 10)
                ->where('listings.pagination.lastPage', 3)
            )
            ->inertiaProps()['listings']['pagination'];

        $urls = [$first['nextUrl'], $first['lastUrl'], ...array_column(array_filter($first['links'], static fn (array $link): bool => $link['type'] === 'page'), 'url')];

        foreach ($urls as $url) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $this->assertSame('active', $query['status']);
            $this->assertSame('title', $query['sort']);
            $this->assertSame('asc', $query['dir']);
            $this->assertSame('10', $query['per_page']);
        }

        $last = $this->get($first['lastUrl'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('listings.items', 3)
            ->where('listings.pagination.from', 21)
            ->where('listings.pagination.to', 23)
            ->where('listings.pagination.nextUrl', null)
        )->inertiaProps()['listings']['pagination'];

        $this->assertNotNull($last['previousUrl']);

        parse_str((string) parse_url($first['sizes'][2]['url'], PHP_URL_QUERY), $sizeQuery);
        $this->assertSame(['status' => 'active', 'sort' => 'title', 'dir' => 'asc', 'per_page' => '50'], $sizeQuery);
    }

    public function test_changing_the_size_from_a_later_page_returns_to_the_first_page(): void
    {
        $source = Source::query()->where('code', 'fake_source')->firstOrFail();
        SourceListing::factory()->count(30)->create(['source_id' => $source->id]);

        $sizes = $this->get(route('listings.index', ['per_page' => 10, 'page' => 3]))->assertOk()->inertiaProps()['listings']['pagination']['sizes'];

        parse_str((string) parse_url($sizes[0]['url'], PHP_URL_QUERY), $query);
        $this->assertArrayNotHasKey('page', $query);
    }

    public function test_applications_are_paged_after_filtering_and_sorting_with_a_total(): void
    {
        ExternalApplicationRecord::factory()->count(12)->create(['user_id' => $this->admin->id, 'status' => 'applied']);
        ExternalApplicationRecord::factory()->count(3)->create(['user_id' => $this->admin->id, 'status' => 'offer']);
        ExternalApplicationRecord::factory()->create(['status' => 'applied']);

        $this->get(route('applications.index', ['per_page' => 10]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows', 10)
                ->where('pagination.total', 15)
                ->where('pagination.lastPage', 2)
            );

        $this->get(route('applications.index', ['per_page' => 10, 'page' => 2, 'stage' => 'applied']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rows', 2)
                ->where('pagination.total', 12)
                ->where('pagination.from', 11)
                ->where('pagination.to', 12)
            );

        // A page past the end shows the last page instead of nothing.
        $this->get(route('applications.index', ['per_page' => 10, 'page' => 40]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 5)->where('pagination.page', 2));
    }

    public function test_the_notification_outbox_is_paged_for_the_viewer_only(): void
    {
        $channelId = $this->channelOf($this->admin);
        $this->outboxRows($this->admin, $channelId, 12);
        $this->outboxRows(User::factory()->create(), $this->channelOf(User::factory()->create()), 4);

        $this->get(route('notifications.index', ['per_page' => 10]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('outbox', 10)
                ->where('outboxPagination.total', 12)
                ->where('outboxPagination.lastPage', 2)
            );

        $this->get(route('notifications.index', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('outbox', 2)->where('outboxPagination.from', 11));
    }

    private function channelOf(User $user): string
    {
        $id = (string) Str::uuid7();

        DB::table('notification_channels')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'type' => 'discord_webhook',
            'name' => 'Channel '.$id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function outboxRows(User $user, string $channelId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('notification_outbox')->insert([
                'id' => (string) Str::uuid7(),
                'user_id' => $user->id,
                'channel_id' => $channelId,
                'event_type' => 'new_match',
                'event_version' => 'v1',
                'idempotency_key' => 'key-'.Str::uuid7(),
                'status' => 'SENT',
                'payload' => json_encode(['title' => 'Role '.$i], JSON_THROW_ON_ERROR),
                'created_at' => now()->addSeconds($i),
                'updated_at' => now(),
            ]);
        }
    }
}
