<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * Saving, switching, copying and archiving a preset, and what each does to
 * matching and the feed.
 */
class PresetManagementTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.admin.email' => 'admin@sift.test']);
        $this->admin = User::factory()->admin()->create(['email' => 'admin@sift.test']);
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
    private function activePreset(array $overrides = [], int $priority = 100): PresetVersion
    {
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document($overrides), 'Backend roles', $priority);

        return app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    private function listing(string $externalId, ListingWorkMode $mode = ListingWorkMode::Remote): void
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, 'workMode' => $mode]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = [], string $description = 'Backend roles', int $priority = 100): array
    {
        return [
            'configuration' => json_encode($this->document($overrides), JSON_THROW_ON_ERROR),
            'description' => $description,
            'priority' => $priority,
        ];
    }

    private function preset(string $presetId): RolePresetRecord
    {
        return RolePresetRecord::query()->findOrFail($presetId);
    }

    private function versionCount(string $presetId): int
    {
        return RolePresetVersionRecord::query()->where('preset_id', $presetId)->count();
    }

    public function test_saving_a_changed_configuration_activates_a_new_version_and_the_feed_follows(): void
    {
        $first = $this->activePreset();
        $this->listing('hybrid-1', ListingWorkMode::Hybrid);
        $this->assertSame(1, ClusterFeedItemRecord::query()->count());

        $this->put(route('presets.update', $first->presetId), $this->form(['name' => 'Remote PHP', 'workModes' => ['remote']]))
            ->assertRedirect(route('presets.show', $first->presetId))
            ->assertSessionHas('success', 'Saved. Version 2 is now active, and listings are being re-evaluated in the background.');

        $preset = $this->preset($first->presetId);
        $second = RolePresetVersionRecord::query()->where('preset_id', $first->presetId)->where('version', 2)->sole();
        $this->assertSame($second->id, $preset->active_version_id);
        $this->assertSame('Remote PHP', $preset->name);
        $this->assertSame(0, ClusterFeedItemRecord::query()->count(), 'the hybrid listing no longer matches');
    }

    public function test_saving_an_unchanged_configuration_creates_no_version_and_schedules_nothing(): void
    {
        $first = $this->activePreset();
        Queue::fake();

        $this->put(route('presets.update', $first->presetId), $this->form())
            ->assertSessionHas('success', 'Saved. The configuration did not change, so version 1 stays active.');

        $this->assertSame(1, $this->versionCount($first->presetId));
        $this->assertSame($first->id, $this->preset($first->presetId)->active_version_id);
        Queue::assertNothingPushed();
    }

    public function test_saving_the_content_of_an_older_version_activates_it_again(): void
    {
        $first = $this->activePreset();
        $this->put(route('presets.update', $first->presetId), $this->form(['workModes' => ['remote']]));

        $this->put(route('presets.update', $first->presetId), $this->form());

        $this->assertSame(2, $this->versionCount($first->presetId));
        $this->assertSame($first->id, $this->preset($first->presetId)->active_version_id);
    }

    public function test_description_and_priority_are_saved_without_a_new_version(): void
    {
        $first = $this->activePreset();

        $this->put(route('presets.update', $first->presetId), $this->form(description: '  ', priority: 7))->assertSessionHasNoErrors();

        $preset = $this->preset($first->presetId);
        $this->assertNull($preset->description);
        $this->assertSame(7, $preset->priority);
        $this->assertSame(1, $this->versionCount($first->presetId));
    }

    public function test_a_priority_change_hands_the_feed_row_to_the_other_preset(): void
    {
        $preferred = $this->activePreset(['name' => 'A'], priority: 10);
        $other = $this->activePreset(['name' => 'B'], priority: 20);
        $this->listing('remote-1');
        $this->assertSame($preferred->presetId, ClusterFeedItemRecord::query()->sole()->preset_id);

        $this->put(route('presets.update', $other->presetId), $this->form(['name' => 'B'], priority: 1));

        $this->assertSame($other->presetId, ClusterFeedItemRecord::query()->sole()->preset_id);
    }

    public function test_an_invalid_save_changes_nothing(): void
    {
        $first = $this->activePreset();

        $this->put(route('presets.update', $first->presetId), $this->form(['skills' => ['requiredAny' => ['no-such-skill']]], description: 'Changed', priority: 5))
            ->assertSessionHasErrors(['configuration.skills.requiredAny']);

        $preset = $this->preset($first->presetId);
        $this->assertSame('Backend roles', $preset->description);
        $this->assertSame(100, $preset->priority);
        $this->assertSame(1, $this->versionCount($first->presetId));
    }

    public function test_a_disabled_preset_leaves_the_feed_and_is_not_evaluated(): void
    {
        $version = $this->activePreset();
        $this->listing('remote-1');
        $this->assertSame(1, ClusterFeedItemRecord::query()->count());

        $this->patch(route('presets.enabled.update', $version->presetId), ['enabled' => false])->assertSessionHas('success');

        $this->assertSame(0, ClusterFeedItemRecord::query()->count());

        $evaluations = MatchEvaluationRecord::query()->count();
        $this->listing('remote-2');
        $this->assertSame($evaluations, MatchEvaluationRecord::query()->count());
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());
    }

    public function test_enabling_a_preset_again_evaluates_what_arrived_while_it_was_off(): void
    {
        $version = $this->activePreset();
        $this->patch(route('presets.enabled.update', $version->presetId), ['enabled' => false]);
        $this->listing('remote-1');

        $this->patch(route('presets.enabled.update', $version->presetId), ['enabled' => true])->assertSessionHas('success');

        $this->assertSame(1, ClusterFeedItemRecord::query()->count());
    }

    public function test_switching_to_the_current_state_schedules_nothing(): void
    {
        $version = $this->activePreset();
        Queue::fake();

        $this->patch(route('presets.enabled.update', $version->presetId), ['enabled' => true])->assertSessionHasNoErrors();

        Queue::assertNothingPushed();
    }

    public function test_the_enabled_state_must_be_given(): void
    {
        $version = $this->activePreset();

        $this->patch(route('presets.enabled.update', $version->presetId))->assertSessionHasErrors('enabled');

        $this->assertTrue($this->preset($version->presetId)->enabled);
    }

    public function test_archiving_removes_the_preset_from_the_feed_and_keeps_its_history(): void
    {
        $version = $this->activePreset();
        $this->listing('remote-1');
        $this->assertSame(1, ClusterFeedItemRecord::query()->count());

        $this->delete(route('presets.destroy', $version->presetId))->assertRedirect(route('presets.index'))->assertSessionHas('success');

        $this->assertNotNull($this->preset($version->presetId)->archived_at);
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());
        $this->assertSame(1, $this->versionCount($version->presetId));

        $evaluations = MatchEvaluationRecord::query()->count();
        $this->listing('remote-2');
        $this->assertSame($evaluations, MatchEvaluationRecord::query()->count());
        $this->assertSame(0, Artisan::call('feed:rebuild'));
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());
    }

    public function test_the_feed_falls_back_to_the_next_preset_when_the_winner_is_archived(): void
    {
        $winner = $this->activePreset(['name' => 'A'], priority: 10);
        $runnerUp = $this->activePreset(['name' => 'B'], priority: 20);
        $this->listing('remote-1');

        $this->delete(route('presets.destroy', $winner->presetId));

        $this->assertSame($runnerUp->presetId, ClusterFeedItemRecord::query()->sole()->preset_id);
    }

    public function test_archived_presets_are_listed_only_on_request(): void
    {
        $kept = $this->activePreset(['name' => 'Kept']);
        $gone = $this->activePreset(['name' => 'Gone']);
        $this->delete(route('presets.destroy', $gone->presetId));

        $this->get(route('presets.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('presets', 1)
            ->where('presets.0.id', $kept->presetId)
            ->where('archivedCount', 1)
            ->where('showArchived', false));

        $this->get(route('presets.index', ['archived' => 1]))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('presets', 2)
            ->where('presets.0.name', 'Gone')
            ->whereNot('presets.0.archivedAt', null)
            ->where('showArchived', true));

        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('options.presets', 1));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function changesAnArchivedPresetRefuses(): array
    {
        return [
            'saving' => ['put', 'presets.update'],
            'switching' => ['patch', 'presets.enabled.update'],
            'adding a version' => ['post', 'presets.versions.store'],
            'the edit form' => ['get', 'presets.versions.create'],
        ];
    }

    #[DataProvider('changesAnArchivedPresetRefuses')]
    public function test_an_archived_preset_refuses_changes(string $method, string $route): void
    {
        $version = $this->activePreset();
        $this->delete(route('presets.destroy', $version->presetId));

        $this->{$method}(route($route, $version->presetId), $method === 'get' ? [] : [...$this->form(['workModes' => ['remote']]), 'enabled' => false])
            ->assertRedirect()
            ->assertSessionHas('error', 'This preset is archived and cannot be changed. Duplicate it to work with a copy.');

        $this->assertSame(1, $this->versionCount($version->presetId));
        $this->assertTrue($this->preset($version->presetId)->enabled);
    }

    public function test_an_archived_preset_refuses_a_rollback(): void
    {
        $first = $this->activePreset();
        $this->put(route('presets.update', $first->presetId), $this->form(['workModes' => ['remote']]));
        $second = $this->preset($first->presetId)->active_version_id;
        $this->delete(route('presets.destroy', $first->presetId));

        $this->post(route('presets.versions.activate', [$first->presetId, $first->id]), ['confirm' => true])->assertSessionHas('error');

        $this->assertSame($second, $this->preset($first->presetId)->active_version_id);
    }

    public function test_duplicating_makes_a_switched_off_copy_that_matches_nothing_yet(): void
    {
        $source = $this->activePreset(priority: 30);
        $this->listing('remote-1');

        $response = $this->post(route('presets.duplicate', $source->presetId))->assertSessionHas('success');

        $copy = RolePresetRecord::query()->whereKeyNot($source->presetId)->sole();
        $response->assertRedirect(route('presets.versions.create', $copy->id));
        $this->assertSame('PHP backend (copy)', $copy->name);
        $this->assertSame('Backend roles', $copy->description);
        $this->assertSame(30, $copy->priority);
        $this->assertFalse($copy->enabled);
        $this->assertNotNull($copy->active_version_id);
        $this->assertSame(1, $this->versionCount($copy->id));
        $this->assertSame($source->presetId, ClusterFeedItemRecord::query()->sole()->preset_id);
    }

    public function test_an_archived_preset_can_be_duplicated_to_bring_it_back(): void
    {
        $source = $this->activePreset(['name' => str_repeat('n', 120)]);
        $this->delete(route('presets.destroy', $source->presetId));

        $this->post(route('presets.duplicate', $source->presetId))->assertSessionHas('success');

        $copy = RolePresetRecord::query()->whereNull('archived_at')->sole();
        $this->assertSame(str_repeat('n', 113).' (copy)', $copy->name);
    }

    public function test_the_term_endpoint_lists_the_taxonomy_of_one_type(): void
    {
        $response = $this->getJson(route('presets.terms', 'technology'))->assertOk();

        $this->assertContains(['code' => 'php', 'label' => 'PHP'], $response->json('terms'));
        $this->assertNotContains('backend', array_column($response->json('terms'), 'code'));
        $this->getJson(route('presets.terms', 'role'))->assertOk()->assertJsonFragment(['code' => 'backend']);
        $this->getJson('/presets/terms/location')->assertNotFound();
    }

    public function test_the_edit_form_offers_the_parsers_choices(): void
    {
        $version = $this->activePreset();

        $this->get(route('presets.versions.create', $version->presetId))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('options.workModes', ['remote', 'hybrid', 'onsite'])
            ->where('options.unknownFields', ['salary', 'seniority', 'workMode', 'contract', 'location', 'officeFrequency'])
            ->has('options.weightComponents', 8)
            ->where('urls.terms.technology', route('presets.terms', 'technology', absolute: false))
            ->where('defaults.description', 'Backend roles'));
    }
}
