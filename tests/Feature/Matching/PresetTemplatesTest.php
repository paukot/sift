<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Contracts\PresetTemplateSource;
use App\Modules\Matching\Application\Data\PresetTemplate;
use App\Modules\Matching\Application\InstallPresetTemplates;
use App\Modules\Matching\Application\PresetTermChecker;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

class PresetTemplatesTest extends TestCase
{
    use RefreshDatabase, RunsArtisanCommands;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->admin = User::factory()->create();
    }

    public function test_the_shipped_templates_are_the_two_documented_presets(): void
    {
        $codes = array_map(static fn ($template): string => $template->code, app(PresetTemplateSource::class)->all());

        $this->assertSame(['php-laravel-poland-remote', 'playwright-typescript'], $codes);
    }

    public function test_every_template_is_valid_and_uses_only_known_taxonomy_codes(): void
    {
        foreach (app(PresetTemplateSource::class)->all() as $template) {
            $configuration = (new PresetConfigurationParser)->parse($template->configuration);

            app(PresetTermChecker::class)->assertKnown($configuration);

            $this->assertSame(100, array_sum($configuration->weights->normalized()), $template->code);
            $this->assertNotSame('', $template->description);
        }
    }

    public function test_the_php_template_separates_backend_roles_from_wordpress_style_roles(): void
    {
        $template = $this->template('php-laravel-poland-remote');
        $configuration = (new PresetConfigurationParser)->parse($template->configuration);

        $this->assertContains('php', $configuration->skills->requiredAny);
        $this->assertContains('laravel', $configuration->skills->requiredAny);
        $this->assertContains('php-8', $configuration->skills->preferred);
        $this->assertContains('testing', $configuration->skills->preferred);
        $this->assertContains('WordPress', $configuration->titleExcludeAny);
        $this->assertContains('wordpress', $configuration->skills->excludedRequiredSkills);
        $this->assertSame(1, $configuration->maxOfficeDaysPerWeek);
    }

    public function test_the_playwright_template_requires_playwright_and_only_prefers_typescript(): void
    {
        $configuration = (new PresetConfigurationParser)->parse($this->template('playwright-typescript')->configuration);

        $this->assertSame(['playwright'], $configuration->skills->requiredAny);
        $this->assertContains('typescript', $configuration->skills->preferred);
        $this->assertNotContains('typescript', $configuration->skills->requiredAny);
    }

    public function test_installing_creates_inactive_presets_and_marks_their_template(): void
    {
        $result = app(InstallPresetTemplates::class)($this->admin->tenant_id, $this->admin->id);

        $this->assertSame(['php-laravel-poland-remote', 'playwright-typescript'], $result->created);
        $this->assertSame([], $result->existing);
        $this->assertSame(2, RolePresetRecord::query()->count());

        $preset = app(PresetRepository::class)->findByTemplate($this->admin->tenant_id, 'php-laravel-poland-remote');

        $this->assertNotNull($preset);
        $this->assertSame('PHP / Laravel Poland Remote', $preset->name);
        $this->assertNull($preset->activeVersionId);
        $this->assertCount(1, app(PresetRepository::class)->versionsOf($preset->id));
    }

    public function test_installing_twice_changes_nothing(): void
    {
        $install = app(InstallPresetTemplates::class);
        $install($this->admin->tenant_id, $this->admin->id);
        $again = $install($this->admin->tenant_id, $this->admin->id);

        $this->assertSame([], $again->created);
        $this->assertSame(['php-laravel-poland-remote', 'playwright-typescript'], $again->existing);
        $this->assertSame(2, RolePresetRecord::query()->count());
    }

    public function test_each_tenant_gets_its_own_copy(): void
    {
        $other = User::factory()->create();
        $install = app(InstallPresetTemplates::class);

        $install($this->admin->tenant_id, $this->admin->id);
        $result = $install($other->tenant_id, $other->id);

        $this->assertCount(2, $result->created);
        $this->assertSame(4, RolePresetRecord::query()->count());
    }

    public function test_the_database_allows_one_preset_per_template_and_tenant(): void
    {
        app(InstallPresetTemplates::class)($this->admin->tenant_id, $this->admin->id);

        $this->expectException(QueryException::class);

        RolePresetRecord::factory()->create([
            'owner_user_id' => $this->admin->id,
            'tenant_id' => $this->admin->tenant_id,
            'template_code' => 'playwright-typescript',
        ]);
    }

    public function test_hand_made_presets_are_not_limited_by_the_template_index(): void
    {
        RolePresetRecord::factory()->count(2)->create(['owner_user_id' => $this->admin->id, 'tenant_id' => $this->admin->tenant_id]);

        $this->assertSame(2, RolePresetRecord::query()->count());
    }

    public function test_the_command_installs_for_the_configured_admin_and_is_repeatable(): void
    {
        config()->set('sift.admin.email', $this->admin->email);

        $this->command('presets:install-templates')
            ->expectsOutputToContain('Installed php-laravel-poland-remote (inactive).')
            ->assertSuccessful();
        $this->command('presets:install-templates')
            ->expectsOutputToContain('Already installed: playwright-typescript.')
            ->assertSuccessful();

        $this->assertSame(2, RolePresetRecord::query()->count());
    }

    public function test_the_command_fails_clearly_without_an_admin(): void
    {
        $this->command('presets:install-templates', ['--email' => 'nobody@example.test'])
            ->expectsOutputToContain('There is no account with that email.')
            ->assertFailed();
    }

    public function test_the_command_names_the_missing_taxonomy_when_it_was_not_synced(): void
    {
        DB::table('taxonomy_aliases')->delete();
        DB::table('taxonomy_terms')->delete();

        $this->command('presets:install-templates', ['--email' => $this->admin->email])
            ->expectsOutputToContain('Run taxonomy:sync and try again.')
            ->assertFailed();

        $this->assertSame(0, RolePresetRecord::query()->count());
    }

    public function test_the_database_seeder_installs_the_templates_for_the_admin(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, RolePresetRecord::query()->whereNotNull('template_code')->count());
    }

    private function template(string $code): PresetTemplate
    {
        foreach (app(PresetTemplateSource::class)->all() as $template) {
            if ($template->code === $code) {
                return $template;
            }
        }

        $this->fail("Template {$code} is not shipped.");
    }
}
