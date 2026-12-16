<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\CreatePresetVersion;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PresetVersionActivated;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use Tests\TestCase;

class PresetVersioningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->admin = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function document(array $overrides = []): array
    {
        return array_merge([
            'name' => 'PHP backend',
            'roles' => ['backend', 'fullstack'],
            'titleIncludeAny' => ['PHP', 'Laravel'],
            'titleExcludeAny' => ['WordPress'],
            'skills' => ['requiredAny' => ['php', 'laravel'], 'preferred' => ['postgresql', 'redis'], 'excludedRequiredSkills' => ['wordpress']],
            'seniority' => ['mid', 'senior'],
            'workModes' => ['remote', 'hybrid'],
            'contracts' => ['b2b', 'employment'],
            'salaryFloors' => [['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b']],
            'unknownPolicies' => ['salary' => 'penalize', 'seniority' => 'allow', 'workMode' => 'reject', 'contract' => 'reject', 'location' => 'allow'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function create(array $overrides = []): PresetVersion
    {
        return app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document($overrides));
    }

    private function presetName(string $presetId): string
    {
        $preset = app(PresetRepository::class)->find($presetId);

        $this->assertNotNull($preset);

        return $preset->name;
    }

    public function test_creating_a_preset_stores_an_inactive_first_version(): void
    {
        $version = $this->create();

        $this->assertSame(1, $version->version);
        $this->assertSame(MatchingVersions::MATCHER, $version->matcherVersion);
        $this->assertSame(MatchingVersions::RANKING, $version->rankingVersion);
        $this->assertSame($version->configuration->hash(), $version->configurationHash);
        $this->assertNull($version->activatedAt);

        $preset = app(PresetRepository::class)->find($version->presetId);

        $this->assertNotNull($preset);
        $this->assertSame('PHP backend', $preset->name);
        $this->assertSame($this->admin->tenant_id, $preset->tenantId);
        $this->assertNull($preset->activeVersionId);
    }

    public function test_the_stored_configuration_round_trips_to_the_same_hash(): void
    {
        $version = $this->create();

        $reloaded = app(PresetRepository::class)->findVersion($version->id);

        $this->assertNotNull($reloaded);
        $this->assertSame($version->configurationHash, $reloaded->configuration->hash());
        $this->assertEquals($version->configuration, $reloaded->configuration);
    }

    public function test_an_edit_creates_the_next_version_and_leaves_the_old_one_untouched(): void
    {
        $first = $this->create();
        $before = RolePresetVersionRecord::query()->findOrFail($first->id)->getAttributes();

        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['seniority' => ['senior']]));

        $this->assertSame(2, $second->version);
        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($first->configurationHash, $second->configurationHash);
        $this->assertSame($before, RolePresetVersionRecord::query()->findOrFail($first->id)->getAttributes());
        $this->assertSame(['mid', 'senior'], app(PresetRepository::class)->findVersion($first->id)?->configuration->seniority);
    }

    public function test_saving_identical_content_returns_the_existing_version(): void
    {
        $first = $this->create();

        $again = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, array_reverse($this->document(), true));

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, RolePresetVersionRecord::query()->count());
    }

    public function test_reverting_to_old_content_reuses_the_old_version(): void
    {
        $first = $this->create();
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['seniority' => ['senior']]));

        $reverted = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document());

        $this->assertSame($first->id, $reverted->id);
        $this->assertSame(2, RolePresetVersionRecord::query()->count());
        $this->assertNotSame($second->id, $reverted->id);
    }

    public function test_version_numbers_are_sequential_per_preset(): void
    {
        $first = $this->create();
        $other = $this->create(['name' => 'Another']);

        $create = app(CreatePresetVersion::class);
        $v2 = $create($first->presetId, $this->admin->id, $this->document(['maxListingAgeDays' => 30]));
        $v3 = $create($first->presetId, $this->admin->id, $this->document(['maxListingAgeDays' => 14]));
        $otherV2 = $create($other->presetId, $this->admin->id, $this->document(['name' => 'Another', 'maxListingAgeDays' => 30]));

        $this->assertSame([2, 3, 2], [$v2->version, $v3->version, $otherV2->version]);
    }

    public function test_an_invalid_document_creates_nothing(): void
    {
        try {
            $this->create(['weights' => ['role' => -5]]);
            $this->fail('The document was accepted.');
        } catch (InvalidPresetConfiguration $exception) {
            $this->assertTrue($exception->has('weights.role'));
        }

        $this->assertSame(0, RolePresetRecord::query()->count());
        $this->assertSame(0, RolePresetVersionRecord::query()->count());
    }

    public function test_an_unknown_taxonomy_code_is_rejected_with_its_path(): void
    {
        try {
            $this->create(['skills' => ['requiredAny' => ['php', 'fortran77'], 'preferred' => ['rest']]]);
            $this->fail('The document was accepted.');
        } catch (InvalidPresetConfiguration $exception) {
            $this->assertTrue($exception->has('skills.requiredAny'));
            $this->assertTrue($exception->has('skills.preferred'));
            $this->assertStringContainsString('fortran77', $exception->violations['skills.requiredAny'][0]);
        }

        $this->assertSame(0, RolePresetRecord::query()->count());
    }

    public function test_unknown_role_seniority_and_contract_codes_are_rejected(): void
    {
        try {
            $this->create(['roles' => ['wizard'], 'seniority' => ['demigod'], 'contracts' => ['barter']]);
            $this->fail('The document was accepted.');
        } catch (InvalidPresetConfiguration $exception) {
            $this->assertEqualsCanonicalizing(['roles', 'seniority', 'contracts'], array_keys($exception->violations));
        }
    }

    public function test_a_failed_edit_leaves_the_preset_as_it_was(): void
    {
        $first = $this->create();

        try {
            app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['skills' => ['requiredAny' => ['nope']]]));
            $this->fail('The document was accepted.');
        } catch (InvalidPresetConfiguration) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, RolePresetVersionRecord::query()->count());
    }

    public function test_editing_an_unknown_preset_is_refused(): void
    {
        $this->expectException(LogicException::class);

        app(CreatePresetVersion::class)('00000000-0000-7000-8000-000000000000', $this->admin->id, $this->document());
    }

    public function test_activation_points_the_preset_at_the_version_and_stamps_it_once(): void
    {
        Event::fake([PresetVersionActivated::class]);

        $first = $this->create();
        $activated = app(ActivatePresetVersion::class)($first->presetId, $first->id);

        $this->assertNotNull($activated->activatedAt);
        $this->assertSame($first->id, app(PresetRepository::class)->find($first->presetId)?->activeVersionId);

        Event::assertDispatched(PresetVersionActivated::class, fn (PresetVersionActivated $event): bool => $event->versionId === $first->id
            && $event->previousVersionId === null
            && $event->version === 1
            && $event->configurationHash === $first->configurationHash);
    }

    public function test_activating_the_active_version_again_is_a_no_op(): void
    {
        Event::fake([PresetVersionActivated::class]);

        $first = $this->create();
        $activate = app(ActivatePresetVersion::class);
        $activate($first->presetId, $first->id);
        $activate($first->presetId, $first->id);

        Event::assertDispatchedTimes(PresetVersionActivated::class, 1);
    }

    public function test_rollback_reactivates_an_old_version_without_changing_any_version(): void
    {
        Event::fake([PresetVersionActivated::class]);

        $first = $this->create();
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['seniority' => ['senior']]));
        $activate = app(ActivatePresetVersion::class);
        $activate($first->presetId, $first->id);
        $firstStamp = RolePresetVersionRecord::query()->findOrFail($first->id)->activated_at;
        $activate($first->presetId, $second->id);
        $rolledBack = $activate($first->presetId, $first->id);

        $this->assertSame($first->id, app(PresetRepository::class)->find($first->presetId)?->activeVersionId);
        $this->assertEquals($firstStamp, $rolledBack->activatedAt);
        $this->assertSame(2, RolePresetVersionRecord::query()->count());

        Event::assertDispatched(PresetVersionActivated::class, fn (PresetVersionActivated $event): bool => $event->versionId === $first->id && $event->previousVersionId === $second->id);
    }

    public function test_a_version_of_another_preset_cannot_be_activated(): void
    {
        $first = $this->create();
        $other = $this->create(['name' => 'Other']);

        $this->expectException(LogicException::class);

        app(ActivatePresetVersion::class)($first->presetId, $other->id);
    }

    public function test_the_label_follows_the_name_of_the_newest_draft_then_the_activated_version(): void
    {
        $first = $this->create();
        $names = [];
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['name' => 'PHP backend v2']));
        $names[] = $this->presetName($first->presetId);

        app(ActivatePresetVersion::class)($first->presetId, $second->id);
        app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['name' => 'Draft only', 'maxListingAgeDays' => 7]));
        $names[] = $this->presetName($first->presetId);

        $this->assertSame(['PHP backend v2', 'PHP backend v2'], $names);
    }

    public function test_the_database_refuses_to_change_or_delete_a_version(): void
    {
        $version = $this->create();

        foreach ([
            fn () => DB::update("UPDATE role_preset_versions SET configuration = '{}'::jsonb WHERE id = ?", [$version->id]),
            fn () => DB::update('UPDATE role_preset_versions SET version = 9 WHERE id = ?', [$version->id]),
            fn () => DB::update("UPDATE role_preset_versions SET configuration_hash = repeat('a', 64) WHERE id = ?", [$version->id]),
            fn () => DB::update("UPDATE role_preset_versions SET matcher_version = 'x' WHERE id = ?", [$version->id]),
            fn () => DB::delete('DELETE FROM role_preset_versions WHERE id = ?', [$version->id]),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('The database allowed a change to an immutable version.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('immutable', $exception->getMessage());
            }
        }
    }

    public function test_the_activation_time_can_be_set_once_and_never_changed(): void
    {
        $version = $this->create();

        DB::update('UPDATE role_preset_versions SET activated_at = now() WHERE id = ?', [$version->id]);

        $this->expectException(QueryException::class);

        DB::update("UPDATE role_preset_versions SET activated_at = now() + interval '1 day' WHERE id = ?", [$version->id]);
    }

    public function test_the_database_refuses_a_second_version_with_the_same_content(): void
    {
        $version = $this->create();

        $this->expectException(QueryException::class);

        RolePresetVersionRecord::factory()->create([
            'preset_id' => $version->presetId,
            'version' => 2,
            'configuration_hash' => $version->configurationHash,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_versions_are_listed_newest_first(): void
    {
        $first = $this->create();
        $create = app(CreatePresetVersion::class);
        $create($first->presetId, $this->admin->id, $this->document(['maxListingAgeDays' => 30]));
        $create($first->presetId, $this->admin->id, $this->document(['maxListingAgeDays' => 14]));

        $numbers = array_map(static fn ($version): int => $version->version, app(PresetRepository::class)->versionsOf($first->presetId));

        $this->assertSame([3, 2, 1], $numbers);
    }
}
