<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Infrastructure\Discord\DiscordChannelTransportRouter;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use App\Modules\Settings\Application\ApplyStoredSettings;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\SetSourceEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const KEY = 'test-gemini-key-0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 10:00:00');
        $this->seedSources();
        $this->signInAsOwner();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function save(string $group, array $input): void
    {
        $this->put(route('settings.update', $group), $input)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function mayRequest(string $sourceCode, string $url): bool
    {
        $policy = $this->app->make(GetEffectivePolicy::class)($sourceCode);
        $this->assertNotNull($policy);

        return $this->app->make(PolicyGate::class)->evaluate($policy, 'GET', $url)->isAllowed();
    }

    private function policyVersion(string $sourceCode): int
    {
        return $this->app->make(GetEffectivePolicy::class)($sourceCode)->version ?? 0;
    }

    public function test_only_the_owner_sees_and_changes_the_settings(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('settings.index'))->assertForbidden();
        $this->put(route('settings.update', 'ai'), ['gemini_model' => 'other-model'])->assertForbidden();

        auth()->logout();
        $this->get(route('settings.index'))->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('app_settings')->count());
    }

    public function test_a_saved_key_is_stored_encrypted_used_and_never_sent_to_the_browser(): void
    {
        $this->save('ai', ['gemini_api_key' => self::KEY]);

        $stored = DB::table('app_settings')->where('key', 'sift.ai.api_key')->sole();
        $this->assertTrue((bool) $stored->is_secret);
        $this->assertStringNotContainsString(self::KEY, (string) $stored->value);
        $this->assertSame(self::KEY, config('sift.ai.api_key'));

        $response = $this->get(route('settings.index'));
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Settings/Index')
            ->where('groups.1.settings.0.field', 'gemini_api_key')
            ->where('groups.1.settings.0.value', null)
            ->where('groups.1.settings.0.isSet', true)
            ->where('groups.1.settings.0.origin', 'saved')
        );
        $this->assertStringNotContainsString(self::KEY, (string) $response->getContent());
    }

    public function test_an_empty_secret_keeps_the_saved_one_and_reset_removes_it(): void
    {
        $this->save('ai', ['gemini_api_key' => self::KEY]);
        $this->save('ai', ['gemini_api_key' => '']);
        $this->assertSame(self::KEY, config('sift.ai.api_key'));

        $this->save('ai', ['reset' => ['gemini_api_key']]);

        $this->assertSame(0, DB::table('app_settings')->count());
        $this->assertSame('', (string) config('sift.ai.api_key'));
    }

    public function test_a_rejected_secret_is_not_kept_in_the_session(): void
    {
        $this->put(route('settings.update', 'discord'), ['discord_bot_token' => 'has spaces in it'])
            ->assertSessionHasErrors('discord_bot_token');

        $this->assertNull(session()->getOldInput('discord_bot_token'));
        $this->assertSame(0, DB::table('app_settings')->count());
    }

    public function test_only_what_differs_from_the_value_in_force_is_stored(): void
    {
        config(['sift.sources.pracuj_pl.keywords' => ['php', 'laravel'], 'sift.sources.pracuj_pl.pages_per_keyword' => 2]);

        $this->save('collection', ['pracuj_pl_keywords' => ' PHP, Vue , vue,', 'pracuj_pl_pages' => '2']);

        $this->assertSame(['sift.sources.pracuj_pl.keywords'], DB::table('app_settings')->pluck('key')->all());
        $this->assertSame(['php', 'vue'], config('sift.sources.pracuj_pl.keywords'));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function refusedValues(): array
    {
        return [
            'a term with a slash' => [['pracuj_pl_keywords' => 'php, ../konto'], 'pracuj_pl_keywords.1'],
            'a term with a wildcard' => [['no_fluff_jobs_lists' => '*'], 'no_fluff_jobs_lists.0'],
            'a page name that would be percent-encoded and never match' => [['bulldogjob_lists' => 'React Native'], 'bulldogjob_lists.0'],
            'no term at all' => [['bulldogjob_lists' => ' , '], 'bulldogjob_lists'],
            'polling more often than every 15 minutes' => [['pracuj_pl_interval' => '5'], 'pracuj_pl_interval'],
        ];
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('refusedValues')]
    public function test_a_value_that_could_widen_a_request_or_hammer_a_board_is_refused(array $input, string $error): void
    {
        $this->put(route('settings.update', 'collection'), $input)->assertSessionHasErrors($error);

        $this->assertSame(0, DB::table('app_settings')->count());
    }

    public function test_a_new_skill_is_allowed_by_a_new_policy_version_and_reset_withdraws_it(): void
    {
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
        $this->assertFalse($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/python'));
        $version = $this->policyVersion('no_fluff_jobs');

        $this->save('collection', ['no_fluff_jobs_lists' => 'php, python']);

        $this->assertSame($version + 1, $this->policyVersion('no_fluff_jobs'));
        $this->assertTrue($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/python'));
        $this->assertTrue($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/python?page=2'));
        $this->assertFalse($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/job/python-developer'));

        $this->save('collection', ['reset' => ['no_fluff_jobs_lists']]);

        $this->assertFalse($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/python'));
    }

    public function test_a_new_bulldogjob_skill_is_allowed_as_the_adapter_will_spell_it(): void
    {
        $this->app->make(SetSourceEnabled::class)('bulldogjob', true);

        $this->save('collection', ['bulldogjob_lists' => 'PHP, Node.js']);

        $this->assertTrue($this->mayRequest('bulldogjob', 'https://bulldogjob.pl/companies/jobs/s/skills,Node.js'));
    }

    public function test_a_queued_job_sees_a_change_and_a_reset_brings_the_environment_back(): void
    {
        config(['sift.ai.model' => 'from-environment']);
        // Each job is serialized, so what it saw has to come back through the cache.
        $run = function (): void {
            dispatch(function (): void {
                cache()->put('seen', [...cache()->get('seen', []), config('sift.ai.model')]);
            });
        };

        $this->save('ai', ['gemini_model' => 'from-settings']);
        config(['sift.ai.model' => 'stale-in-this-worker']);
        $run();
        DB::table('app_settings')->delete();
        $run();

        $this->assertSame(['from-settings', 'from-environment'], cache()->get('seen'));
    }

    public function test_turning_discord_test_mode_off_swaps_the_fake_transport_for_the_real_one(): void
    {
        $this->assertSame(FakeChannelDeliveryTransport::class, $this->transportInUse());

        $this->save('discord', ['discord_test_mode' => false]);

        $this->assertSame(DiscordChannelTransportRouter::class, $this->transportInUse());
    }

    private function transportInUse(): string
    {
        return $this->app->make(ChannelDeliveryTransport::class)::class;
    }

    public function test_the_import_command_copies_environment_values_once_without_printing_them(): void
    {
        config(['sift.ai.api_key' => self::KEY]);
        $_SERVER['SIFT_GEMINI_API_KEY'] = self::KEY;

        try {
            $this->command('settings:import-env')
                ->expectsOutputToContain('SIFT_GEMINI_API_KEY')
                ->doesntExpectOutputToContain(self::KEY)
                ->assertSuccessful()
                ->run();
            config(['sift.ai.api_key' => null]);
            $this->app->make(ApplyStoredSettings::class)();
        } finally {
            $_SERVER['SIFT_GEMINI_API_KEY'] = '';
        }

        $this->assertSame(self::KEY, config('sift.ai.api_key'));
    }
}
