<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\CreatePresetVersion;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\PresetVersionActivated;
use App\Modules\Matching\Infrastructure\Jobs\RecalculatePresetVersionJob;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class PresetPagesTest extends TestCase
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
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function document(array $overrides = []): array
    {
        return array_merge([
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function presetOf(User $user, array $overrides = []): PresetVersion
    {
        return app(CreatePreset::class)($user->tenant_id, $user->id, $this->document($overrides));
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function configurationText(array $document): string
    {
        return json_encode($document, JSON_THROW_ON_ERROR);
    }

    private function listing(string $externalId, ListingWorkMode $mode = ListingWorkMode::Remote): void
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, 'workMode' => $mode]);
    }

    private function intruder(): User
    {
        return User::factory()->create(['email' => 'intruder@sift.test']);
    }

    public function test_guests_cannot_use_presets_and_a_member_cannot_reach_the_admins(): void
    {
        $version = $this->presetOf($this->admin);
        $routes = [
            ['get', route('presets.index')],
            ['get', route('presets.create')],
            ['post', route('presets.store')],
            ['post', route('presets.preview')],
            ['get', route('presets.show', $version->presetId)],
            ['get', route('presets.versions.create', $version->presetId)],
            ['post', route('presets.versions.store', $version->presetId)],
            ['post', route('presets.versions.preview', [$version->presetId, $version->id])],
            ['post', route('presets.versions.activate', [$version->presetId, $version->id])],
            ['get', route('presets.terms', 'technology')],
            ['put', route('presets.update', $version->presetId)],
            ['patch', route('presets.enabled.update', $version->presetId)],
            ['post', route('presets.duplicate', $version->presetId)],
            ['delete', route('presets.destroy', $version->presetId)],
        ];

        $this->app['auth']->forgetGuards();
        foreach ($routes as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }

        $this->actingAs($this->intruder());
        $this->get(route('presets.show', $version->presetId))->assertNotFound();
        $this->get(route('presets.versions.create', $version->presetId))->assertNotFound();
        $this->post(route('presets.versions.preview', [$version->presetId, $version->id]))->assertNotFound();
        $this->post(route('presets.versions.activate', [$version->presetId, $version->id]), ['confirm' => true])->assertNotFound();
        $this->post(route('presets.duplicate', $version->presetId))->assertNotFound();
        $this->delete(route('presets.destroy', $version->presetId))->assertNotFound();

        $preset = RolePresetRecord::query()->sole();
        $this->assertNull($preset->active_version_id);
        $this->assertNull($preset->archived_at);
        $this->assertTrue($preset->enabled);
    }

    public function test_the_list_shows_the_admins_presets_with_their_state_and_match_counts(): void
    {
        $active = $this->presetOf($this->admin, ['name' => 'Active one']);
        $this->presetOf($this->admin, ['name' => 'Draft one']);
        app(ActivatePresetVersion::class)($active->presetId, $active->id);
        $this->listing('offer-1');
        $other = User::factory()->create();
        $this->presetOf($other, ['name' => 'Someone else']);

        $this->get(route('presets.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presets/Index')
                ->has('presets', 2)
                ->where('presets.0.name', 'Active one')
                ->where('presets.0.activeVersion.version', 1)
                ->where('presets.0.matchCount', 1)
                ->where('presets.0.urls.show', route('presets.show', $active->presetId, absolute: false))
                ->where('presets.1.name', 'Draft one')
                ->where('presets.1.activeVersion', null)
                ->where('presets.1.matchCount', 0)
                ->where('urls.create', route('presets.create', absolute: false))
            );
    }

    public function test_a_preset_of_someone_else_is_not_found_on_every_route(): void
    {
        $other = User::factory()->create();
        $theirs = $this->presetOf($other);
        $own = $this->presetOf($this->admin);

        $this->get(route('presets.show', $theirs->presetId))->assertNotFound();
        $this->get(route('presets.versions.create', $theirs->presetId))->assertNotFound();
        $this->post(route('presets.versions.store', $theirs->presetId), ['configuration' => $this->configurationText($this->document(['name' => 'Hijack']))])->assertNotFound();
        $this->post(route('presets.versions.preview', [$theirs->presetId, $theirs->id]))->assertNotFound();
        $this->post(route('presets.versions.activate', [$theirs->presetId, $theirs->id]), ['confirm' => true])->assertNotFound();
        $this->post(route('presets.versions.activate', [$own->presetId, $theirs->id]), ['confirm' => true])->assertNotFound();
        $this->put(route('presets.update', $theirs->presetId), ['configuration' => $this->configurationText($this->document(['name' => 'Hijack'])), 'priority' => 100])->assertNotFound();
        $this->patch(route('presets.enabled.update', $theirs->presetId), ['enabled' => false])->assertNotFound();
        $this->post(route('presets.duplicate', $theirs->presetId))->assertNotFound();
        $this->delete(route('presets.destroy', $theirs->presetId))->assertNotFound();

        $this->assertSame(1, RolePresetVersionRecord::query()->where('preset_id', $theirs->presetId)->count());
        $untouched = RolePresetRecord::query()->findOrFail($theirs->presetId);
        $this->assertNull($untouched->active_version_id);
        $this->assertNull($untouched->archived_at);
        $this->assertTrue($untouched->enabled);
        $this->assertSame(2, RolePresetRecord::query()->count());
    }

    public function test_the_create_form_starts_from_a_valid_canonical_configuration(): void
    {
        $this->get(route('presets.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presets/Editor')
                ->where('mode', 'create')
                ->where('preset', null)
                ->where('defaults.priority', 100)
                ->where('urls.submit', route('presets.store', absolute: false))
                ->where('urls.preview', route('presets.preview', absolute: false))
                ->where('configuration', fn ($text): bool => is_string($text) && json_decode($text, true)['name'] === 'New preset')
            );
    }

    public function test_the_starting_text_is_accepted_as_it_is(): void
    {
        $text = '';
        $this->get(route('presets.create'))->assertInertia(function (AssertableInertia $page) use (&$text): void {
            $text = $page->toArray()['props']['configuration'];
        });

        $this->post(route('presets.store'), ['configuration' => $text, 'priority' => 100])->assertSessionHasNoErrors();

        $this->assertSame(1, RolePresetRecord::query()->count());
    }

    public function test_creating_a_preset_stores_and_activates_its_first_version(): void
    {
        Queue::fake();

        $this->post(route('presets.store'), [
            'configuration' => $this->configurationText($this->document()),
            'description' => '  Backend roles  ',
            'priority' => 30,
        ])->assertRedirect()->assertSessionHas('success');

        $preset = RolePresetRecord::query()->firstOrFail();
        $this->assertSame('PHP backend', $preset->name);
        $this->assertSame('Backend roles', $preset->description);
        $this->assertSame(30, $preset->priority);
        $this->assertSame($this->admin->id, $preset->owner_user_id);
        $this->assertSame($this->admin->tenant_id, $preset->tenant_id);
        $version = RolePresetVersionRecord::query()->where('preset_id', $preset->id)->sole();
        $this->assertSame($version->id, $preset->active_version_id);
        Queue::assertPushed(RecalculatePresetVersionJob::class, fn (RecalculatePresetVersionJob $job): bool => $job->presetVersionId === $version->id);
    }

    public function test_an_invalid_configuration_lists_every_violation_and_stores_nothing(): void
    {
        $response = $this->post(route('presets.store'), [
            'configuration' => $this->configurationText(['name' => '', 'roles' => ['backend'], 'bogus' => 1, 'eligibilityThreshold' => 900]),
            'priority' => 100,
        ]);

        $response->assertSessionHasErrors(['configuration.name', 'configuration.bogus', 'configuration.eligibilityThreshold']);
        $this->assertStringStartsWith('bogus: ', session('errors')->get('configuration.bogus')[0]);
        $this->assertSame(0, RolePresetRecord::query()->count());
    }

    public function test_a_code_missing_from_the_taxonomy_is_reported_by_its_field(): void
    {
        $this->post(route('presets.store'), [
            'configuration' => $this->configurationText($this->document(['skills' => ['requiredAny' => ['no-such-skill']]])),
            'priority' => 100,
        ])->assertSessionHasErrors(['configuration.skills.requiredAny']);

        $this->assertSame(0, RolePresetRecord::query()->count());
    }

    public function test_text_that_is_not_a_json_object_is_refused(): void
    {
        foreach (['{not json', '[1, 2]', '"text"', '5'] as $text) {
            $this->post(route('presets.store'), ['configuration' => $text, 'priority' => 100])->assertSessionHasErrors('configuration');
        }

        $this->post(route('presets.store'), ['priority' => 100])->assertSessionHasErrors('configuration');
        $this->post(route('presets.store'), ['configuration' => $this->configurationText($this->document()), 'priority' => 0])->assertSessionHasErrors('priority');
        $this->post(route('presets.store'), ['configuration' => $this->configurationText($this->document()), 'priority' => 100000])->assertSessionHasErrors('priority');
        $this->assertSame(0, RolePresetRecord::query()->count());
    }

    public function test_the_show_page_gives_the_history_with_the_rollback_and_active_flags(): void
    {
        $first = $this->presetOf($this->admin);
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['workModes' => ['remote']]));
        app(ActivatePresetVersion::class)($first->presetId, $second->id);

        $this->get(route('presets.show', $first->presetId))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presets/Show')
                ->where('preset.name', 'PHP backend')
                ->where('activeVersionId', $second->id)
                ->has('versions', 2)
                ->where('versions.0.version', 2)
                ->where('versions.0.isActive', true)
                ->where('versions.0.isRollback', false)
                ->where('versions.0.summary.workModes', ['remote'])
                ->where('versions.0.urls.activate', route('presets.versions.activate', [$first->presetId, $second->id], absolute: false))
                ->where('versions.1.version', 1)
                ->where('versions.1.isActive', false)
                ->where('versions.1.isRollback', true)
                ->where('versions.1.activatedAt', null)
                ->where('versions.1.configurationJson', fn ($text): bool => json_decode($text, true)['workModes'] === ['hybrid', 'remote'])
            );
    }

    public function test_the_version_form_starts_from_the_chosen_version_or_the_active_one(): void
    {
        $first = $this->presetOf($this->admin);
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['workModes' => ['remote']]));
        app(ActivatePresetVersion::class)($first->presetId, $second->id);

        $this->get(route('presets.versions.create', $first->presetId))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Presets/Editor')
                ->where('mode', 'version')
                ->where('baseVersion', 2)
                ->where('preset.name', 'PHP backend')
                ->where('urls.submit', route('presets.update', $first->presetId, absolute: false))
            );

        $this->get(route('presets.versions.create', [$first->presetId, 'from' => $first->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('baseVersion', 1));

        $this->get(route('presets.versions.create', [$first->presetId, 'from' => 'not-a-uuid']))->assertSessionHasErrors('from');
    }

    public function test_the_edit_form_opens_with_a_skill_from_analytics_added_but_not_saved(): void
    {
        $preset = $this->presetOf($this->admin);
        $form = fn (string $skill): array => $this->get(route('presets.versions.create', [$preset->presetId, 'skill' => $skill]))->assertOk()->inertiaProps();

        $props = $form('mysql');
        $this->assertSame('MySQL', $props['addedSkill']);
        $this->assertSame(['mysql'], json_decode($props['configuration'], true)['skills']['neutral']);
        $this->assertSame(1, RolePresetVersionRecord::query()->count());

        // Already in the preset, and not a technology Sift knows: the form opens as it is.
        foreach (['laravel', 'no-such-skill'] as $code) {
            $props = $form($code);
            $this->assertNull($props['addedSkill']);
            $this->assertSame([], json_decode($props['configuration'], true)['skills']['neutral']);
        }
    }

    public function test_saving_a_changed_configuration_adds_the_next_version_without_touching_the_others(): void
    {
        $first = $this->presetOf($this->admin);
        Queue::fake();

        $this->post(route('presets.versions.store', $first->presetId), ['configuration' => $this->configurationText($this->document(['workModes' => ['remote']]))])
            ->assertRedirect(route('presets.show', $first->presetId))
            ->assertSessionHas('success', 'Saved as version 2. It is not active yet.');

        $this->assertSame([1, 2], RolePresetVersionRecord::query()->where('preset_id', $first->presetId)->orderBy('version')->pluck('version')->all());
        $this->assertNull(RolePresetRecord::query()->findOrFail($first->presetId)->active_version_id);
        Queue::assertNothingPushed();
    }

    public function test_saving_the_same_configuration_again_says_so_and_adds_nothing(): void
    {
        $first = $this->presetOf($this->admin);

        $this->post(route('presets.versions.store', $first->presetId), ['configuration' => $this->configurationText($this->document())])
            ->assertSessionHas('success', 'That configuration is already version 1, so nothing new was saved.');

        $this->assertSame(1, RolePresetVersionRecord::query()->where('preset_id', $first->presetId)->count());
    }

    public function test_an_invalid_new_version_lists_the_problems_and_stores_nothing(): void
    {
        $first = $this->presetOf($this->admin);

        $this->post(route('presets.versions.store', $first->presetId), ['configuration' => $this->configurationText($this->document(['roles' => ['no-such-role'], 'bogus' => true]))])
            ->assertSessionHasErrors(['configuration.bogus']);
        $this->post(route('presets.versions.store', $first->presetId), ['configuration' => $this->configurationText($this->document(['roles' => ['no-such-role']]))])
            ->assertSessionHasErrors(['configuration.roles']);

        $this->assertSame(1, RolePresetVersionRecord::query()->where('preset_id', $first->presetId)->count());
    }

    public function test_a_draft_preview_answers_with_json_and_creates_nothing(): void
    {
        $this->listing('remote-1');
        $this->listing('onsite-1', ListingWorkMode::Onsite);
        Queue::fake();

        $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText($this->document())])
            ->assertOk()
            ->assertJsonPath('evaluatedCount', 2)
            ->assertJsonPath('eligibleCount', 1)
            ->assertJsonPath('excludedCount', 1)
            ->assertJsonPath('exclusions.0.code', 'WORK_MODE_MISMATCH')
            ->assertJsonPath('exclusions.0.label', 'Work mode mismatch')
            ->assertJsonPath('exclusions.0.count', 1)
            ->assertJsonPath('warnings', [])
            ->assertJsonCount(1, 'included')
            ->assertJsonCount(1, 'excluded')
            ->assertJsonPath('included.0.eligible', true)
            ->assertJsonPath('excluded.0.eligible', false)
            ->assertJsonPath('excluded.0.reasons.0.severity', fn ($severity): bool => in_array($severity, ['hard_failure', 'penalty', 'match', 'note'], true))
            ->assertJsonStructure(['evaluatedAt', 'alertEligibleCount', 'alertsLastSevenDays', 'eligibilityThreshold', 'notificationThreshold', 'included' => [['listingId', 'listingUrl', 'title', 'score', 'components', 'reasons' => [['code', 'label', 'severity', 'evidence']]]]]);

        $this->assertSame(0, RolePresetRecord::query()->count());
        $this->assertSame(0, MatchEvaluationRecord::query()->count());
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_preview_that_selects_nothing_carries_the_zero_match_warning(): void
    {
        $this->listing('remote-1');

        $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText($this->document(['skills' => ['requiredAny' => ['python'], 'preferred' => []]]))])
            ->assertOk()
            ->assertJsonPath('eligibleCount', 0)
            ->assertJsonCount(1, 'warnings')
            ->assertJsonPath('warnings.0', 'This configuration selects none of the 1 stored listings. Check the most common exclusions before activating it.')
            ->assertJsonPath('exclusions.0.code', 'REQUIRED_SKILL_MISSING');
    }

    public function test_a_preview_without_any_stored_listing_says_it_cannot_tell(): void
    {
        $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText($this->document())])
            ->assertOk()
            ->assertJsonPath('evaluatedCount', 0)
            ->assertJsonPath('warnings', ['There are no stored listings to evaluate yet, so this preview cannot say what the preset would select.']);
    }

    public function test_a_preview_that_selects_nearly_everything_warns_that_it_is_broad(): void
    {
        foreach (range(1, 10) as $number) {
            $this->listing("offer-{$number}");
        }

        $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText($this->document())])
            ->assertOk()
            ->assertJsonPath('eligibleCount', 10)
            ->assertJsonPath('warnings.0', 'This configuration selects 10 of 10 listings. It may be too broad to be a useful filter.');
    }

    public function test_a_noisy_preview_warns_about_the_alert_volume(): void
    {
        foreach (range(1, 16) as $number) {
            $this->listing("offer-{$number}");
        }

        $response = $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText($this->document(['eligibilityThreshold' => 10, 'notificationThreshold' => 10]))])
            ->assertOk()
            ->assertJsonPath('alertsLastSevenDays', 16);

        $this->assertContains('It would have raised 16 alerts in the last 7 days. Raise the notification threshold to quieten it.', $response->json('warnings'));
    }

    public function test_an_invalid_draft_preview_answers_422_with_every_problem(): void
    {
        $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText(['name' => '', 'roles' => ['backend'], 'bogus' => 1])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['configuration.name', 'configuration.bogus']);

        $this->postJson(route('presets.preview'), ['configuration' => '{broken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['configuration']);

        $this->postJson(route('presets.preview'), [])->assertUnprocessable()->assertJsonValidationErrors(['configuration']);
    }

    public function test_a_stored_version_can_be_previewed_without_activating_it(): void
    {
        $version = $this->presetOf($this->admin);
        $this->listing('remote-1');
        Queue::fake();

        $this->postJson(route('presets.versions.preview', [$version->presetId, $version->id]))
            ->assertOk()
            ->assertJsonPath('eligibleCount', 1);

        $this->assertNull(RolePresetRecord::query()->findOrFail($version->presetId)->active_version_id);
        $this->assertSame(0, MatchEvaluationRecord::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_activation_needs_the_confirmation_the_page_asks_for(): void
    {
        $version = $this->presetOf($this->admin);
        Event::fake([PresetVersionActivated::class]);

        $this->post(route('presets.versions.activate', [$version->presetId, $version->id]))->assertSessionHasErrors('confirm');
        $this->post(route('presets.versions.activate', [$version->presetId, $version->id]), ['confirm' => false])->assertSessionHasErrors('confirm');

        $this->assertNull(RolePresetRecord::query()->findOrFail($version->presetId)->active_version_id);
        Event::assertNotDispatched(PresetVersionActivated::class);
    }

    public function test_activation_switches_the_version_and_schedules_the_recalculation(): void
    {
        $version = $this->presetOf($this->admin);
        $this->listing('remote-1');
        Queue::fake();

        $this->post(route('presets.versions.activate', [$version->presetId, $version->id]), ['confirm' => true])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($version->id, RolePresetRecord::query()->findOrFail($version->presetId)->active_version_id);
        Queue::assertPushed(RecalculatePresetVersionJob::class, fn (RecalculatePresetVersionJob $job): bool => $job->presetVersionId === $version->id);
        Queue::assertPushed(RecalculatePresetVersionJob::class, 1);
    }

    public function test_activating_the_already_active_version_does_nothing_more(): void
    {
        $version = $this->presetOf($this->admin);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        Queue::fake();

        $this->post(route('presets.versions.activate', [$version->presetId, $version->id]), ['confirm' => true])
            ->assertSessionHas('error', 'Version 1 is already the active version.');

        Queue::assertNothingPushed();
    }

    public function test_rolling_back_activates_the_older_version_and_recalculates_it(): void
    {
        $first = $this->presetOf($this->admin);
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['workModes' => ['remote']]));
        app(ActivatePresetVersion::class)($first->presetId, $second->id);
        $this->listing('hybrid-1', ListingWorkMode::Hybrid);
        Queue::fake();

        $this->post(route('presets.versions.activate', [$first->presetId, $first->id]), ['confirm' => true])->assertSessionHas('success');

        $this->assertSame($first->id, RolePresetRecord::query()->findOrFail($first->presetId)->active_version_id);
        $this->assertSame(2, RolePresetVersionRecord::query()->where('preset_id', $first->presetId)->count(), 'a rollback adds no version');
        Queue::assertPushed(RecalculatePresetVersionJob::class, fn (RecalculatePresetVersionJob $job): bool => $job->presetVersionId === $first->id);
    }

    public function test_the_whole_cycle_preview_activate_and_the_feed_fills_in(): void
    {
        $this->listing('remote-1');
        $this->listing('onsite-1', ListingWorkMode::Onsite);

        $this->postJson(route('presets.preview'), ['configuration' => $this->configurationText($this->document())])->assertJsonPath('eligibleCount', 1);
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());

        $this->post(route('presets.store'), ['configuration' => $this->configurationText($this->document()), 'priority' => 100]);

        $this->assertSame(1, ClusterFeedItemRecord::query()->count());
        $this->get(route('presets.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('presets.0.matchCount', 1)
            ->where('presets.0.activeVersion.version', 1));
    }
}
