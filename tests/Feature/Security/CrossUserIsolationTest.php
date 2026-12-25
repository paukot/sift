<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Notifications\Infrastructure\Models\NotificationChannelModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * What a member can reach of the admin's data and controls: nothing. Every
 * registered route has to be listed here under what protects it, so a new
 * route fails this test until somebody has decided.
 */
class CrossUserIsolationTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    /** Open to everyone, or only ever about the visitor's own session. */
    private const PUBLIC_ROUTES = ['login', 'login.store', 'logout', 'up'];

    /** Operating the sources and the installation: a member is refused. */
    private const ADMIN_ROUTES = [
        'listings.index', 'listings.show', 'clusters.split',
        'duplicates.index', 'duplicates.show', 'duplicates.same', 'duplicates.different', 'duplicates.skip',
        'settings.index', 'settings.update', 'settings.discord.test',
        'people.index', 'people.store', 'people.password', 'people.destroy',
        'operations.sources.index', 'operations.sources.show', 'operations.sources.circuit.reset',
        'operations.sources.enabled.update', 'operations.sources.runs.store', 'operations.sources.runs.store-all',
        'operations.quarantine.index', 'operations.quarantine.discard',
        'storage.local', 'storage.local.upload',
    ];

    /** Aimed at one of the admin's records: a member finds nothing there. */
    private const FOREIGN_RECORD_ROUTES = [
        'applications.update', 'applications.stage', 'applications.follow-up', 'applications.destroy',
        'applications.kit.cvs.update', 'applications.kit.cvs.destroy', 'applications.kit.cvs.offer', 'applications.kit.cvs.file',
        'applications.kit.answers.update', 'applications.kit.answers.destroy',
        'workflow.notes.destroy', 'workflow.tags.destroy',
        'presets.show', 'presets.update', 'presets.destroy', 'presets.enabled.update', 'presets.duplicate', 'presets.export',
        'presets.versions.create', 'presets.versions.store', 'presets.versions.preview', 'presets.versions.activate',
        'notifications.channels.update', 'notifications.channels.destroy', 'notifications.channels.verify',
        'notifications.channels.resend-verification', 'notifications.channels.test',
        'notifications.rules.update', 'notifications.rules.destroy', 'notifications.outbox.retry',
        'settings.blocked-companies.destroy',
    ];

    /** Pages and exports: they show a member only their own rows. */
    private const OWN_DATA_PAGES = [
        'dashboard', 'feed.index', 'feed.export', 'clusters.show', 'applications.index', 'applications.kit.index', 'analytics.index', 'analytics.export',
        'presets.index', 'presets.create', 'presets.terms', 'notifications.index', 'summaries.index',
        'settings.blocked-companies.index', 'account.show',
    ];

    /** Writes that can only ever create or change the member's own rows. */
    private const OWN_DATA_WRITES = [
        'applications.store', 'applications.track', 'workflow.status', 'workflow.restore', 'workflow.follow-up', 'workflow.cv', 'workflow.notes.store',
        'applications.kit.cvs.store', 'applications.kit.answers.store',
        'workflow.tags.store', 'workflow.bulk', 'workflow.undo', 'presets.store', 'presets.preview', 'notifications.channels.store',
        'notifications.rules.store', 'settings.blocked-companies.store', 'settings.timezone', 'account.update',
        'account.password', 'summaries.settings.update', 'summaries.generate',
    ];

    /** Words that only the admin's private data contains. */
    private const SECRETS = [
        'AdminSecretPreset', 'AdminSecretNote', 'admin-secret-tag', 'AdminSecretNextAction', 'AdminSecretCorp',
        'AdminSecretChannel', 'AdminSecretReason', 'AdminSecretBlocked', 'AdminSecretCv', 'AdminSecretAnswer', 'AdminSecretAd',
    ];

    private const UNKNOWN_ID = '01a00000-0000-7000-8000-000000000000';

    private User $admin;

    private User $member;

    /** @var array<string, string> ids of the admin's records */
    private array $owned = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->admin = User::factory()->admin()->create(['email' => 'admin@sift.test']);
        $this->member = User::factory()->create(['email' => 'friend@sift.test']);
        $this->seedAdminsData();
        $this->actingAs($this->member);
    }

    public function test_every_route_is_accounted_for(): void
    {
        $listed = [
            ...self::PUBLIC_ROUTES, ...self::ADMIN_ROUTES, ...self::FOREIGN_RECORD_ROUTES,
            ...self::OWN_DATA_PAGES, ...self::OWN_DATA_WRITES,
        ];
        $registered = [];

        foreach ($this->applicationRoutes() as $route) {
            $registered[] = $route->getName() ?? $route->uri();
        }

        sort($listed);
        sort($registered);
        $registered = array_values(array_unique($registered));

        $this->assertSame($listed, $registered);
    }

    public function test_admin_routes_refuse_a_member(): void
    {
        $parameters = [
            'listing' => SourceListing::query()->firstOrFail()->id, 'cluster' => $this->owned['cluster'],
            'candidate' => self::UNKNOWN_ID, 'record' => self::UNKNOWN_ID, 'user' => $this->admin->id,
            'sourceCode' => $this->source->code, 'group' => 'collection', 'path' => 'private.txt',
        ];

        foreach (self::ADMIN_ROUTES as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $url = route($name, array_intersect_key($parameters, array_flip($route->parameterNames())), false);

            $this->call($route->methods()[0], $url)->assertForbidden();
        }

        $this->assertSame('admin@sift.test', $this->admin->refresh()->email);
        $this->assertNull($this->admin->deleted_at);
    }

    public function test_the_horizon_dashboard_refuses_a_member(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! Str::startsWith($route->uri(), 'horizon')) {
                continue;
            }

            $url = '/'.preg_replace('/\{[^}]+\}/', 'x', $route->uri());

            $this->call($route->methods()[0], $url)->assertForbidden();
        }
    }

    public function test_a_member_cannot_touch_the_admins_records(): void
    {
        $preset = $this->owned['preset'];
        $version = $this->owned['version'];
        $channel = $this->owned['channel'];
        $rule = $this->owned['rule'];
        $configuration = json_encode($this->presetDocument('Hijacked'), JSON_THROW_ON_ERROR);
        $ruleFields = $this->ruleFields($channel, $preset);
        $application = [
            'company' => 'Hijacked', 'title' => 'Hijacked', 'applied_on' => '2026-12-01', 'status' => 'offer',
        ];
        $before = $this->adminsRows();

        $requests = [
            'applications.update' => ['put', [$this->owned['application']], $application],
            'applications.stage' => ['post', [$this->owned['application']], ['status' => 'offer']],
            'applications.follow-up' => ['put', [$this->owned['application']], ['follow_up_on' => '2026-12-31']],
            'applications.destroy' => ['delete', [$this->owned['application']], []],
            'applications.kit.cvs.update' => ['put', [$this->owned['cv']], ['name' => 'Hijacked']],
            'applications.kit.cvs.destroy' => ['delete', [$this->owned['cv']], []],
            'applications.kit.cvs.offer' => ['post', [$this->owned['cv']], []],
            'applications.kit.cvs.file' => ['get', [$this->owned['cv']], []],
            'applications.kit.answers.update' => ['put', [$this->owned['answer']], ['label' => 'Hijacked', 'body' => 'Hijacked']],
            'applications.kit.answers.destroy' => ['delete', [$this->owned['answer']], []],
            'workflow.notes.destroy' => ['delete', [$this->owned['cluster'], $this->owned['note']], []],
            'workflow.tags.destroy' => ['delete', [$this->owned['cluster'], $this->owned['tag']], []],
            'presets.show' => ['get', [$preset], []],
            'presets.update' => ['put', [$preset], ['configuration' => $configuration, 'priority' => 100]],
            'presets.destroy' => ['delete', [$preset], []],
            'presets.enabled.update' => ['patch', [$preset], ['enabled' => false]],
            'presets.duplicate' => ['post', [$preset], []],
            'presets.export' => ['get', [$preset], []],
            'presets.versions.create' => ['get', [$preset], []],
            'presets.versions.store' => ['post', [$preset], ['configuration' => $configuration]],
            'presets.versions.preview' => ['post', [$preset, $version], []],
            'presets.versions.activate' => ['post', [$preset, $version], ['confirm' => true]],
            'notifications.channels.update' => ['patch', [$channel], ['name' => 'Hijacked', 'enabled' => false]],
            'notifications.channels.destroy' => ['delete', [$channel], []],
            'notifications.channels.verify' => ['post', [$channel], ['code' => 'ABC123']],
            'notifications.channels.resend-verification' => ['post', [$channel], []],
            'notifications.channels.test' => ['post', [$channel], []],
            'notifications.rules.update' => ['patch', [$rule], $ruleFields],
            'notifications.rules.destroy' => ['delete', [$rule], []],
            'notifications.outbox.retry' => ['post', [$this->owned['outbox']], []],
            'settings.blocked-companies.destroy' => ['delete', [$this->owned['block']], []],
        ];

        $this->assertEqualsCanonicalizing(self::FOREIGN_RECORD_ROUTES, array_keys($requests));

        foreach ($requests as $name => [$method, $parameters, $data]) {
            $response = $this->{$method}(route($name, $parameters), ...($method === 'get' ? [] : [$data]));

            // Not found, or for the workflow's idempotent deletes a redirect that changed nothing.
            $this->assertContains($response->getStatusCode(), str_starts_with($name, 'workflow.') ? [302, 404] : [404], $name);
        }

        $this->assertSame($before, $this->adminsRows());
    }

    public function test_a_member_cannot_borrow_the_admins_channel_or_preset(): void
    {
        $this->post(route('notifications.rules.store'), $this->ruleFields($this->owned['channel'], $this->owned['preset']));
        $this->post(route('notifications.channels.store'), [
            'type' => 'discord_dm', 'name' => 'Mine', 'discord_user_id' => '223456789012345678',
            'fallback_channel_id' => $this->owned['channel'],
        ]);

        $this->assertSame(0, DB::table('notification_rules')->where('user_id', $this->member->id)->count());
        $this->assertSame(0, DB::table('notification_channels')->where('user_id', $this->member->id)->whereNotNull('fallback_channel_id')->count());
    }

    public function test_a_member_cannot_send_the_admins_cv(): void
    {
        $this->post(route('workflow.status', $this->owned['cluster']), ['status' => 'applied', 'cv_id' => $this->owned['cv']])->assertSessionHas('error');
        $this->post(route('applications.store'), [
            'company' => 'Mine', 'title' => 'Engineer', 'applied_on' => '2026-12-01', 'status' => 'applied', 'cv_id' => $this->owned['cv'],
        ])->assertSessionHas('error');

        $this->assertSame(0, DB::table('user_job_states')->where('user_id', $this->member->id)->count());
        $this->assertSame(0, DB::table('user_external_applications')->where('user_id', $this->member->id)->count());
    }

    public function test_a_member_cannot_ask_for_source_health_alerts(): void
    {
        $this->post(route('notifications.channels.store'), [
            'type' => 'discord_webhook', 'name' => 'Mine',
            'webhook_url' => 'https://discord.com/api/webhooks/223456789012345678/member-token',
        ]);
        $channel = NotificationChannelModel::query()->where('user_id', $this->member->id)->firstOrFail()->id;

        $this->post(route('notifications.rules.store'), [...$this->ruleFields($channel, null), 'event_types' => ['source_health']])
            ->assertSessionHasErrors('event_types.0');
    }

    public function test_pages_and_exports_show_a_member_none_of_the_admins_data(): void
    {
        $urls = $this->ownDataUrls();

        $this->assertEqualsCanonicalizing(self::OWN_DATA_PAGES, array_keys($urls));

        foreach ($urls as $name => $url) {
            $body = $this->body($url, $name === 'analytics.export' ? [200, 404] : [200], $name);

            foreach (self::SECRETS as $secret) {
                $this->assertStringNotContainsStringIgnoringCase($secret, $body, "{$name} shows {$secret}");
            }
        }
    }

    /** The control for the test above: the words it looks for really are on these pages. */
    public function test_the_admin_sees_each_secret_on_those_pages(): void
    {
        $this->actingAs($this->admin);
        $seen = '';

        foreach ($this->ownDataUrls() as $name => $url) {
            $seen .= $this->body($url, $name === 'analytics.export' ? [200, 404] : [200], $name);
        }

        foreach (self::SECRETS as $secret) {
            $this->assertStringContainsStringIgnoringCase($secret, $seen, "No page shows {$secret}");
        }
    }

    public function test_a_members_work_on_a_shared_vacancy_leaves_the_admins_as_it_was(): void
    {
        $cluster = $this->owned['cluster'];
        $before = $this->adminsRows();

        $this->post(route('workflow.status', $cluster), ['status' => 'dismissed'])->assertSessionHasNoErrors();
        $this->post(route('workflow.undo'), ['clusters' => [$cluster]]);
        $this->post(route('workflow.restore', $cluster));
        $this->put(route('workflow.follow-up', $cluster), ['follow_up_on' => '2026-12-30', 'next_action' => 'Mine']);
        $this->post(route('workflow.notes.store', $cluster), ['body' => 'Mine']);
        $this->put(route('workflow.cv', $cluster), ['cv_id' => $this->owned['cv']]);
        $this->post(route('workflow.tags.store', $cluster), ['name' => 'mine']);
        $this->post(route('workflow.bulk'), ['cluster_ids' => [$cluster], 'action' => 'dismiss']);
        $this->post(route('settings.blocked-companies.store'), ['name' => 'Acme Sp. z o.o.']);

        $this->assertSame($before, $this->adminsRows());
    }

    /**
     * @return array<string, string>
     */
    private function ownDataUrls(): array
    {
        return [
            'dashboard' => route('dashboard'),
            'feed.index' => route('feed.index'),
            'feed.export' => route('feed.export'),
            'clusters.show' => route('clusters.show', $this->owned['cluster']),
            'applications.index' => route('applications.index'),
            'applications.kit.index' => route('applications.kit.index'),
            'analytics.index' => route('analytics.index', ['section' => 'funnel']),
            'analytics.export' => route('analytics.export', ['section' => 'funnel', 'chart' => 'funnel_presets']),
            'presets.index' => route('presets.index', ['archived' => 1]),
            'presets.create' => route('presets.create'),
            'presets.terms' => route('presets.terms', 'technology'),
            'notifications.index' => route('notifications.index'),
            'summaries.index' => route('summaries.index'),
            'settings.blocked-companies.index' => route('settings.blocked-companies.index'),
            'account.show' => route('account.show'),
        ];
    }

    /**
     * @param  list<int>  $statuses
     */
    private function body(string $url, array $statuses, string $name): string
    {
        $response = $this->get($url);
        $this->assertContains($response->getStatusCode(), $statuses, $name);

        return $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
    }

    /**
     * @return list<RegisteredRoute> the routes of the application, without Horizon and development tooling
     */
    private function applicationRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            static fn (RegisteredRoute $route): bool => ! Str::startsWith($route->uri(), ['horizon', '_boost', '_inertia']),
        ));
    }

    /**
     * The admin's private rows as they are stored.
     *
     * @return array<string, string>
     */
    private function adminsRows(): array
    {
        $tables = [
            'user_job_states' => 'user_id', 'user_job_notes' => 'user_id', 'tags' => 'user_id',
            'user_external_applications' => 'user_id', 'user_cvs' => 'user_id', 'user_saved_answers' => 'user_id', 'role_presets' => 'owner_user_id', 'employer_blocks' => 'user_id',
            'notification_channels' => 'user_id', 'notification_rules' => 'user_id', 'notification_outbox' => 'user_id',
        ];
        $rows = [];

        foreach ($tables as $table => $column) {
            $found = DB::table($table)->where($column, $this->admin->id)->orderBy('created_at')->get();
            $this->assertNotEmpty($found, "The test seeds nothing into {$table}.");
            $rows[$table] = $found->toJson();
        }

        $rows['versions'] = DB::table('role_preset_versions')->where('preset_id', $this->owned['preset'])->count().' versions';

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function presetDocument(string $name): array
    {
        return [
            'name' => $name,
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ruleFields(string $channelId, ?string $presetId): array
    {
        return [
            'channel_id' => $channelId,
            'role_preset_id' => $presetId,
            'event_types' => ['new_match'],
            'min_score' => 75,
            'delivery_mode' => 'immediate',
            'digest_hour' => 8,
            'quiet_hours_enabled' => false,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '07:00',
            'quiet_hours_timezone' => 'Europe/Warsaw',
            'max_immediate_per_hour' => 5,
            'max_immediate_per_day' => 20,
            'material_change_cooldown_minutes' => 360,
        ];
    }

    private function seedAdminsData(): void
    {
        $this->actingAs($this->admin);
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->presetDocument('AdminSecretPreset'), priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        $this->record($this->newRun(), ['externalId' => 'offer-1']);
        $cluster = JobClusterRecord::query()->firstOrFail()->id;

        $this->post(route('applications.kit.cvs.store'), [
            'name' => 'AdminSecretCv', 'file' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\nAdminSecretCv"),
        ]);
        $this->post(route('applications.kit.answers.store'), ['label' => 'Notice period', 'body' => 'AdminSecretAnswer']);
        $cv = (string) DB::table('user_cvs')->value('id');
        $this->post(route('workflow.status', $cluster), ['status' => 'applied', 'cv_id' => $cv]);
        // The listing itself is shared, so only the admin's copy of it carries the word.
        DB::table('user_kept_ads')->where('user_id', $this->admin->id)->update(['description' => 'AdminSecretAd']);
        $this->post(route('workflow.notes.store', $cluster), ['body' => 'AdminSecretNote']);
        $this->post(route('workflow.tags.store', $cluster), ['name' => 'admin-secret-tag']);
        $this->put(route('workflow.follow-up', $cluster), ['follow_up_on' => '2026-12-12', 'next_action' => 'AdminSecretNextAction']);
        $this->post(route('applications.store'), [
            'company' => 'AdminSecretCorp', 'title' => 'Engineer', 'applied_on' => '2026-12-01', 'status' => 'applied', 'follow_up_on' => '2026-12-12',
        ]);
        $this->post(route('settings.blocked-companies.store'), ['name' => 'AdminSecretBlocked', 'reason' => 'AdminSecretReason']);
        $this->post(route('notifications.channels.store'), [
            'type' => 'discord_webhook', 'name' => 'AdminSecretChannel',
            'webhook_url' => 'https://discord.com/api/webhooks/123456789012345678/admin-token',
        ]);
        $channel = NotificationChannelModel::query()->where('name', 'AdminSecretChannel')->firstOrFail()->id;
        $this->post(route('notifications.channels.test', $channel));
        $this->post(route('notifications.rules.store'), $this->ruleFields($channel, $version->presetId));

        $this->owned = [
            'preset' => $version->presetId,
            'version' => $version->id,
            'cluster' => $cluster,
            'note' => (string) DB::table('user_job_notes')->where('user_id', $this->admin->id)->value('id'),
            'cv' => $cv,
            'answer' => (string) DB::table('user_saved_answers')->value('id'),
            'tag' => (string) DB::table('tags')->where('user_id', $this->admin->id)->value('id'),
            'application' => (string) DB::table('user_external_applications')->value('id'),
            'channel' => $channel,
            'rule' => (string) DB::table('notification_rules')->value('id'),
            'outbox' => (string) DB::table('notification_outbox')->value('id'),
            'block' => (string) DB::table('employer_blocks')->value('id'),
        ];
    }
}
