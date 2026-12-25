<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Notifications\Application\BuildNotificationDigests;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Application\CreateNotificationRule;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Infrastructure\Models\NotificationOutboxModel;
use App\Modules\Workflow\Infrastructure\Models\EmployerBlockRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Support\OperatesSources;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * Blocking a company on the real path: listings are recorded, evaluated and
 * projected as usual, and the block only decides what is shown and announced.
 */
class BlockedCompaniesTest extends TestCase
{
    use OperatesSources, RecordsListings, RefreshDatabase;

    private const ACME = 'Acme Sp. z o.o.';

    private const ACME_JOB = 'Senior PHP Developer';

    private const GLOBEX_JOB = 'PHP Platform Engineer';

    private const ANONYMOUS_JOB = 'Laravel API Developer';

    private User $admin;

    private string $presetId;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->admin = $this->signInAsAdmin();

        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 60,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        $this->presetId = $version->presetId;
    }

    public function test_blocking_hides_a_company_from_listings_feed_dashboard_and_export(): void
    {
        $this->listAllThree();
        $acme = $this->employer(self::ACME);

        $this->assertEveryViewShows([self::ACME_JOB, self::GLOBEX_JOB, self::ANONYMOUS_JOB]);

        $this->post(route('settings.blocked-companies.store'), ['employer_id' => $acme->id, 'reason' => 'Fake listings'])
            ->assertSessionHas('success');

        // The vacancy without an employer stays visible.
        $this->assertEveryViewShows([self::GLOBEX_JOB, self::ANONYMOUS_JOB]);
        $this->assertTrue($this->props(route('dashboard'))['hidesBlocked']);

        // Source health is about what was collected, so it still counts everything.
        $this->assertSame(3, array_sum(array_column(array_column($this->props(route('operations.sources.index'))['sources'], 'listingCounts'), 'total')));
    }

    public function test_show_blocked_reveals_the_company_marked_as_blocked(): void
    {
        $this->listAllThree();
        $acme = $this->employer(self::ACME);
        $this->post(route('settings.blocked-companies.store'), ['employer_id' => $acme->id]);
        $unblockUrl = route('settings.blocked-companies.destroy', EmployerBlockRecord::query()->sole()->id, false);

        foreach ([
            $this->props(route('listings.index', ['show_blocked' => '1']))['listings']['items'],
            $this->props(route('feed.index', ['show_blocked' => '1']))['items'],
        ] as $items) {
            $blocks = array_column($items, 'block', 'title');

            $this->assertCount(3, $blocks);
            $this->assertSame(['unblockUrl' => $unblockUrl], $blocks[self::ACME_JOB]);
            $this->assertNull($blocks[self::GLOBEX_JOB]);
            $this->assertNull($blocks[self::ANONYMOUS_JOB]);
        }

        $export = $this->get(route('feed.export', ['format' => 'json', 'show_blocked' => '1']))->assertOk();
        $this->assertCount(3, $export->json());

        $row = ClusterFeedItemRecord::query()->where('title', self::ACME_JOB)->sole();
        $this->assertSame($acme->id, $row->employer_id);
        $this->assertSame(['unblockUrl' => $unblockUrl], $this->props(route('clusters.show', $row->cluster_id))['cluster']['block']);
        $this->assertSame(['unblockUrl' => $unblockUrl], $this->props(route('listings.show', $row->representative_listing_id))['listing']['employer']['block']);
    }

    public function test_unblocking_brings_everything_back(): void
    {
        $this->listAllThree();
        $this->post(route('settings.blocked-companies.store'), ['employer_id' => $this->employer(self::ACME)->id]);
        $this->assertEveryViewShows([self::GLOBEX_JOB, self::ANONYMOUS_JOB]);

        $this->delete(route('settings.blocked-companies.destroy', EmployerBlockRecord::query()->sole()->id))
            ->assertSessionHas('success');

        $this->assertEveryViewShows([self::ACME_JOB, self::GLOBEX_JOB, self::ANONYMOUS_JOB]);
        $this->assertSame(0, EmployerBlockRecord::query()->count());
    }

    public function test_no_alert_is_enqueued_for_a_company_blocked_before_it_was_ever_seen(): void
    {
        $this->rule(DeliveryMode::Immediate, NotificationEventType::NewMatch);
        $this->post(route('settings.blocked-companies.store'), ['name' => 'acme SP. z o.o.']);

        $this->listing('acme-1', self::ACME_JOB, self::ACME);
        $this->assertSame(0, NotificationOutboxModel::query()->count());

        $this->listing('globex-1', self::GLOBEX_JOB, 'Globex');
        $this->assertSame(1, NotificationOutboxModel::query()->count());
        $this->assertEveryViewShows([self::GLOBEX_JOB]);
    }

    public function test_a_digest_leaves_out_blocked_companies(): void
    {
        $this->rule(DeliveryMode::HourlyBatch, NotificationEventType::HourlyBatch);
        $this->listAllThree();
        $this->post(route('settings.blocked-companies.store'), ['employer_id' => $this->employer(self::ACME)->id]);

        app(BuildNotificationDigests::class)();

        $payload = NotificationOutboxModel::query()->sole()->payload;
        $titles = array_column($payload['items'], 'title');
        sort($titles);
        $this->assertSame([self::ANONYMOUS_JOB, self::GLOBEX_JOB], $titles);
        $this->assertSame(2, $payload['total_count']);
    }

    public function test_a_name_is_matched_ignoring_case_and_punctuation_and_blocked_only_once(): void
    {
        $this->listing('acme-1', self::ACME_JOB, self::ACME);

        $this->post(route('settings.blocked-companies.store'), ['name' => '  ACME sp. z o.o.! ', 'reason' => 'Spam']);
        $this->post(route('settings.blocked-companies.store'), ['name' => self::ACME, 'reason' => 'Fake listings']);
        $this->post(route('settings.blocked-companies.store'), ['name' => self::ACME]);

        $block = EmployerBlockRecord::query()->sole();
        $this->assertSame(self::ACME, $block->display_name);
        $this->assertSame('Fake listings', $block->reason);
        $this->assertSame($this->employer(self::ACME)->id, $block->employer_id);

        $props = $this->props(route('settings.blocked-companies.index'));
        $this->assertSame([self::ACME], array_column($props['companies'], 'name'));
    }

    public function test_a_block_covers_every_legal_form_of_the_company_and_unblocking_lifts_all_of_them(): void
    {
        $this->listing('acme-1', self::ACME_JOB, self::ACME);
        $this->listing('acme-2', self::GLOBEX_JOB, 'ACME');
        $this->listing('acme-3', self::ANONYMOUS_JOB, 'Acme Polska');

        $this->post(route('settings.blocked-companies.store'), ['name' => 'acme']);
        $this->post(route('settings.blocked-companies.store'), ['employer_id' => $this->employer(self::ACME)->id]);

        $this->assertEveryViewShows([self::ANONYMOUS_JOB]);
        $block = EmployerBlockRecord::query()->sole();

        // Two rows for one company can exist from before legal forms were ignored.
        EmployerBlockRecord::factory()->create(['user_id' => $this->admin->id, 'normalized_name' => 'acme gmbh']);

        $this->delete(route('settings.blocked-companies.destroy', $block->id))->assertSessionHas('success');

        $this->assertSame(0, EmployerBlockRecord::query()->count());
        $this->assertEveryViewShows([self::ACME_JOB, self::GLOBEX_JOB, self::ANONYMOUS_JOB]);
    }

    public function test_the_block_form_suggests_stored_companies(): void
    {
        $this->listAllThree();

        $this->assertSame([self::ACME], $this->props(route('settings.blocked-companies.index', ['q' => 'ACM']))['suggestions']);
        $this->assertSame([], $this->props(route('settings.blocked-companies.index', ['q' => 'a']))['suggestions']);
        $this->assertSame([], $this->props(route('settings.blocked-companies.index'))['suggestions']);
    }

    public function test_invalid_blocks_and_other_users_blocks_are_refused(): void
    {
        $this->post(route('settings.blocked-companies.store'), [])->assertSessionHasErrors('name');
        $this->post(route('settings.blocked-companies.store'), ['name' => '!!!'])->assertSessionHas('error');
        $this->post(route('settings.blocked-companies.store'), ['employer_id' => '00000000-0000-7000-8000-000000000000'])->assertNotFound();

        $someoneElses = EmployerBlockRecord::factory()->create();
        $this->delete(route('settings.blocked-companies.destroy', $someoneElses->id))->assertNotFound();
        $this->assertSame(1, EmployerBlockRecord::query()->count());
        $this->assertSame([], $this->props(route('settings.blocked-companies.index'))['companies']);
    }

    public function test_guests_cannot_manage_blocks_and_a_members_blocks_are_their_own(): void
    {
        $member = User::factory()->create(['email' => 'member@sift.test']);
        $this->actingAs($member);
        $this->post(route('settings.blocked-companies.store'), ['name' => 'Globex']);
        $this->assertSame([$member->id], EmployerBlockRecord::query()->pluck('user_id')->all());

        auth()->logout();
        $this->get(route('settings.blocked-companies.index'))->assertRedirect(route('login'));
    }

    private function listAllThree(): void
    {
        $this->listing('acme-1', self::ACME_JOB, self::ACME);
        $this->listing('globex-1', self::GLOBEX_JOB, 'Globex');
        $this->listing('anonymous-1', self::ANONYMOUS_JOB, null);
    }

    private function listing(string $externalId, string $title, ?string $employerName): void
    {
        $this->record($this->newRun(), [
            'externalId' => $externalId,
            'canonicalUrl' => 'https://jobs.example.test/'.$externalId,
            'title' => $title,
            'normalizedTitle' => mb_strtolower($title),
            'employerName' => $employerName,
        ]);
    }

    private function employer(string $name): Employer
    {
        return Employer::query()->where('canonical_name', $name)->sole();
    }

    private function rule(DeliveryMode $mode, NotificationEventType $event): void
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
            eventTypes: [$event],
            minScore: 50,
            deliveryMode: $mode,
            quietHoursEnabled: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $url): array
    {
        return $this->get($url)->assertOk()->inertiaProps();
    }

    /**
     * @param  list<string>  $titles
     */
    private function assertEveryViewShows(array $titles): void
    {
        sort($titles);

        $views = [
            'listings' => array_column($this->props(route('listings.index'))['listings']['items'], 'title'),
            'feed' => array_column($this->props(route('feed.index'))['items'], 'title'),
        ];

        foreach ($views as $view => $shown) {
            sort($shown);
            $this->assertSame($titles, $shown, $view);
        }

        // The export holds only what a source policy allows, which is not always the title.
        $this->assertCount(count($titles), $this->get(route('feed.export', ['format' => 'json']))->assertOk()->json(), 'export');
        $this->assertSame(count($titles), $this->props(route('dashboard'))['listingCounts']['total'], 'dashboard');
    }
}
