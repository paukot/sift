<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Application\CreateNotificationRule;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Infrastructure\Models\NotificationOutboxModel;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\OperatesSources;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * What keeps the feed trustworthy between changes: repeated postings share a
 * row, expired vacancies step aside, scores follow the calendar, and none of
 * that sends an alert.
 */
class FeedUpkeepTest extends TestCase
{
    use OperatesSources, RecordsListings, RefreshDatabase;

    private const TITLE = 'Senior PHP Developer';

    private User $admin;

    private string $presetId;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->admin = $this->signInAsAdmin();
        $this->presetId = $this->preset();
    }

    public function test_the_postings_of_one_company_under_one_title_share_a_row_that_lists_the_others(): void
    {
        $this->listing('sii-warsaw', ['employerName' => 'Sii', 'publishedAt' => new DateTimeImmutable('2026-12-10 08:00:00+00:00')]);
        $this->listing('sii-krakow', ['employerName' => 'Sii sp. z o.o.', 'locations' => [$this->krakow()], 'publishedAt' => new DateTimeImmutable('2026-12-09 08:00:00+00:00')]);
        $this->listing('sii-polska', ['employerName' => 'Sii Polska']);
        $this->listing('anonymous-1', ['employerName' => null]);
        $this->listing('anonymous-2', ['employerName' => null]);

        $items = $this->items();

        $this->assertCount(4, $items);
        $row = $this->rowOf($items, 'sii-warsaw');
        $this->assertSame([$this->clusterOf('sii-krakow')], array_column($row['postings'], 'clusterId'));
        $this->assertSame(['Krakow'], $row['postings'][0]['cities']);
        $this->assertSame([], $this->rowOf($items, 'sii-polska')['postings']);
    }

    public function test_the_row_shown_is_the_best_posting_that_passes_the_filters(): void
    {
        $this->listing('sii-warsaw', ['employerName' => 'Sii']);
        $this->listing('sii-krakow', ['employerName' => 'Sii', 'locations' => [$this->krakow()], 'publishedAt' => new DateTimeImmutable('2026-12-01 08:00:00+00:00')]);

        $this->assertSame([$this->clusterOf('sii-warsaw')], array_column($this->items(), 'clusterId'));

        $inKrakow = $this->items(['city' => ['krakow']]);
        $this->assertSame([$this->clusterOf('sii-krakow')], array_column($inKrakow, 'clusterId'));
        $this->assertSame([], $inKrakow[0]['postings']);
    }

    public function test_paging_through_grouped_postings_neither_repeats_nor_skips_a_job(): void
    {
        foreach (range(1, 12) as $job) {
            foreach (['a', 'b'] as $posting) {
                $this->listing("job-{$job}-{$posting}", ['title' => "PHP Developer {$job}", 'normalizedTitle' => "php developer {$job}"]);
            }
        }

        $first = $this->props(['per_page' => 10]);
        $second = $this->get($first['pagination']['nextUrl'])->assertOk()->inertiaProps();
        $titles = [...array_column($first['items'], 'title'), ...array_column($second['items'], 'title')];

        $this->assertCount(12, $titles);
        $this->assertCount(12, array_unique($titles));
        $this->assertNull($second['pagination']['nextUrl']);
    }

    public function test_a_row_says_when_the_user_applied_to_another_posting_of_the_same_job(): void
    {
        $this->listing('old', ['employerName' => 'RITS']);
        $this->listing('new', ['employerName' => 'RITS', 'publishedAt' => new DateTimeImmutable('2026-12-11 08:00:00+00:00')]);
        $this->post(route('workflow.status', $this->clusterOf('old')), ['status' => 'applied', 'applied_on' => '2026-12-10'])->assertSessionHasNoErrors();

        $row = $this->rowOf($this->items(), 'new');

        $this->assertSame('2026-12-10', $row['appliedToSibling']);
        $this->assertFalse($row['isApplied']);
    }

    public function test_an_expired_vacancy_is_hidden_unless_asked_for(): void
    {
        $this->listing('open', ['title' => 'Open job', 'normalizedTitle' => 'open job', 'expiresAt' => new DateTimeImmutable('2026-12-17 12:00:00+00:00')]);
        $this->listing('expired', ['title' => 'Expired job', 'normalizedTitle' => 'expired job', 'expiresAt' => new DateTimeImmutable('2026-12-12 12:00:00+00:00')]);
        $this->clock->travelTo('2026-12-13 12:00:00');

        $items = $this->items();
        $this->assertSame(['Open job'], array_column($items, 'title'));
        $this->assertSame('2026-12-17T12:00:00Z', $items[0]['openUntil']);

        $all = $this->items(['expired' => '1']);
        $this->assertCount(2, $all);
        $this->assertTrue($this->rowOf($all, 'expired')['isExpired']);
    }

    public function test_a_posting_that_can_still_be_applied_to_stands_for_its_expired_siblings(): void
    {
        $this->listing('expired', ['publishedAt' => new DateTimeImmutable('2026-12-11 08:00:00+00:00'), 'expiresAt' => new DateTimeImmutable('2026-12-12 12:00:00+00:00')]);
        $this->listing('open', ['publishedAt' => new DateTimeImmutable('2026-12-01 08:00:00+00:00'), 'expiresAt' => new DateTimeImmutable('2026-12-20 12:00:00+00:00')]);
        $this->clock->travelTo('2026-12-13 12:00:00');

        $items = $this->items(['expired' => '1']);

        $this->assertSame([$this->clusterOf('open')], array_column($items, 'clusterId'));
        $this->assertSame([$this->clusterOf('expired')], array_column($items[0]['postings'], 'clusterId'));
    }

    public function test_a_vacancy_still_on_its_board_after_expiring_comes_back(): void
    {
        $expiresAt = new DateTimeImmutable('2026-12-12 12:00:00+00:00');
        $this->listing('extended', ['expiresAt' => $expiresAt]);
        $this->clock->travelTo('2026-12-13 12:00:00');
        $this->listing('extended', ['expiresAt' => $expiresAt]);
        $this->assertSame([], $this->items());

        $this->assertSame(0, Artisan::call('feed:age'));

        $this->assertSame([null], array_column($this->items(), 'openUntil'));
    }

    public function test_a_listing_is_rescored_once_for_each_age_limit_it_passes_and_alerts_nobody(): void
    {
        $this->listing('offer-1');
        $fresh = $this->score();
        $this->alertOnNewMatches();

        // Published on 10 December at 08:00: still two whole days old here.
        $this->clock->travelTo('2026-12-13 07:59:00');
        $this->assertSame(0, Artisan::call('feed:age'));
        $this->assertSame(1, MatchEvaluationRecord::query()->count());

        $this->clock->travelTo('2026-12-13 08:00:00');
        $this->assertSame(0, Artisan::call('feed:age'));
        Artisan::call('feed:age');

        $this->assertSame(2, MatchEvaluationRecord::query()->count());
        $this->assertLessThan($fresh, $this->score());
        $this->assertSame(0, NotificationOutboxModel::query()->count());
    }

    public function test_a_listing_older_than_the_presets_maximum_age_leaves_the_feed(): void
    {
        $this->preset(['name' => 'Fresh only', 'maxListingAgeDays' => 5], onlyThis: true);
        $this->listing('offer-1');
        $this->assertCount(1, $this->items());

        $this->clock->travelTo('2026-12-16 08:00:00');
        $this->assertSame(0, Artisan::call('feed:age'));

        $this->assertSame([], $this->items());
    }

    public function test_merging_vacancies_and_rebuilding_the_feed_repeat_no_alert(): void
    {
        $this->alertOnNewMatches();
        $this->listing('first');
        $this->assertSame(1, NotificationOutboxModel::query()->count());

        // The survivor was never announced itself, only the vacancy it absorbs.
        $survivor = $this->unannounced('second');
        app(MergeClusters::class)($survivor, $this->clusterOf('first'), MergeOrigin::Automatic, 'Same job on two boards.', null, 95);
        $this->assertDatabaseCount('notification_outbox', 1);

        $this->assertSame(0, Artisan::call('feed:rebuild'));
        app(ProjectFeed::class)->forCluster($survivor);
        $this->assertSame(1, NotificationOutboxModel::query()->count());
    }

    private function unannounced(string $externalId): string
    {
        $enabled = DB::table('notification_rules')->update(['enabled' => false]);
        $this->assertSame(1, $enabled);
        $this->listing($externalId);
        DB::table('notification_rules')->update(['enabled' => true]);

        return $this->clusterOf($externalId);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function preset(array $overrides = [], bool $onlyThis = false): string
    {
        if ($onlyThis) {
            DB::table('role_presets')->update(['enabled' => false]);
        }

        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 0,
            'notificationThreshold' => 0,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
            ...$overrides,
        ], priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);

        return $version->presetId;
    }

    private function alertOnNewMatches(): void
    {
        $channel = app(CreateNotificationChannel::class)(
            userId: $this->admin->id,
            type: ChannelType::DiscordWebhook,
            name: 'Alerts',
            webhookUrl: 'https://discord.com/api/webhooks/123456789012345678/webhookSecretTokenForTest',
        )->channel->id;

        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $channel,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 0,
            deliveryMode: DeliveryMode::Immediate,
            quietHoursEnabled: false,
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listing(string $externalId, array $overrides = []): void
    {
        $this->record($this->newRun(), [
            'externalId' => $externalId,
            'canonicalUrl' => 'https://jobs.example.test/'.$externalId,
            'title' => self::TITLE,
            'workMode' => ListingWorkMode::Hybrid,
            ...$overrides,
        ]);
    }

    private function krakow(): ObservedLocation
    {
        return new ObservedLocation('city', 'Kraków', 'krakow', 'PL', false);
    }

    private function clusterOf(string $externalId): string
    {
        return (string) DB::table('job_cluster_members')
            ->where('source_listing_id', SourceListing::query()->where('external_id', $externalId)->sole()->id)
            ->value('cluster_id');
    }

    private function score(): int
    {
        return ClusterFeedItemRecord::query()->sole()->score;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function props(array $query = []): array
    {
        return $this->get(route('feed.index', $query))->assertOk()->inertiaProps();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function items(array $query = []): array
    {
        return $this->props($query)['items'];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function rowOf(array $items, string $externalId): array
    {
        $clusterId = $this->clusterOf($externalId);

        foreach ($items as $item) {
            if ($item['clusterId'] === $clusterId) {
                return $item;
            }
        }

        $this->fail("No feed row for {$externalId}.");
    }
}
