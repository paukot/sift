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
use Illuminate\Support\Collection;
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

    private const BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 10:00:00');
        $this->seedSources();
        $this->signInAsAdmin();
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

    public function test_only_the_admin_sees_and_changes_the_settings(): void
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

    public function test_a_new_skill_needs_no_new_policy_version_because_every_board_page_is_allowed(): void
    {
        $this->app->make(SetSourceEnabled::class)('no_fluff_jobs', true);
        $version = $this->policyVersion('no_fluff_jobs');
        $this->assertTrue($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/python'));

        $this->save('collection', ['no_fluff_jobs_lists' => 'php, python']);

        $this->assertSame($version, $this->policyVersion('no_fluff_jobs'));
        $this->assertTrue($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/pl/python?page=2'));
        $this->assertFalse($this->mayRequest('no_fluff_jobs', 'https://nofluffjobs.com/account/settings'));
    }

    public function test_a_new_rate_is_published_as_a_new_policy_version_of_that_board_only(): void
    {
        $pracuj = $this->policyVersion('pracuj_pl');
        $bulldog = $this->policyVersion('bulldogjob');

        $this->save('collection', ['pracuj_pl_requests_per_minute' => '12', 'pracuj_pl_max_concurrency' => '2']);

        $policy = $this->app->make(GetEffectivePolicy::class)('pracuj_pl');
        $this->assertNotNull($policy);
        $this->assertSame($pracuj + 1, $policy->version);
        $this->assertSame(12, $policy->terms->requestsPerMinute);
        $this->assertSame(2, $policy->terms->maxConcurrency);
        $this->assertSame($bulldog, $this->policyVersion('bulldogjob'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedCollectionControls(): array
    {
        return [
            'more than 30 requests a minute' => [['pracuj_pl_requests_per_minute' => '31'], 'pracuj_pl_requests_per_minute'],
            'no request at all' => [['pracuj_pl_requests_per_minute' => '0'], 'pracuj_pl_requests_per_minute'],
            'more than 5 at once' => [['bulldogjob_max_concurrency' => '6'], 'bulldogjob_max_concurrency'],
            'no day' => [['collection_window_days' => []], 'collection_window_days'],
            'a day that does not exist' => [['collection_window_days' => [1, 8]], 'collection_window_days.1'],
            'a time that is not HH:MM' => [['collection_window_start' => '8:00'], 'collection_window_start'],
            'an end before the start' => [['collection_window_start' => '18:00', 'collection_window_end' => '08:00'], 'collection_window_end'],
            'an end before the start in force' => [['collection_window_end' => '07:00'], 'collection_window_end'],
            'a timezone that does not exist' => [['collection_window_timezone' => 'Europe/Atlantis'], 'collection_window_timezone'],
            'a board window that crosses midnight' => [['no_fluff_jobs_window_start' => '22:00', 'no_fluff_jobs_window_end' => '02:00'], 'no_fluff_jobs_window_end'],
            'more than 90 days of fetched pages' => [['raw_body_retention_days' => '91'], 'raw_body_retention_days'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('refusedCollectionControls')]
    public function test_a_rate_window_or_retention_that_cannot_work_is_refused(array $input, string $error): void
    {
        $this->put(route('settings.update', 'collection'), $input)->assertSessionHasErrors($error);

        $this->assertSame(0, DB::table('app_settings')->count());
    }

    public function test_the_collection_window_is_published_to_every_board_and_a_board_may_keep_its_own(): void
    {
        $versions = array_map($this->policyVersion(...), self::BOARDS);

        $this->save('collection', [
            'collection_window_days' => [7, 6],
            'collection_window_start' => '09:00',
            'collection_window_end' => '13:30',
            'collection_window_timezone' => 'America/New_York',
            'bulldogjob_window_own' => true,
            'bulldogjob_window_any_time' => true,
        ]);

        $this->assertSame([6, 7], config('sift.collection.window.days'));

        foreach (self::BOARDS as $index => $code) {
            $this->assertSame($versions[$index] + 1, $this->policyVersion($code), $code);
            $window = $this->app->make(GetEffectivePolicy::class)($code)?->terms->pollingWindow;
            $this->assertSame($code === 'bulldogjob' ? null : 'Sat,Sun 09:00-13:30 America/New_York', $window?->describe(), $code);
        }

        $this->assertSame(1, $this->policyVersion('fake_source'), 'The fake source keeps no window.');
    }

    public function test_any_time_drops_the_window_and_turning_it_off_brings_it_back(): void
    {
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        $this->freezeClockAt('2026-12-12 23:00:00');
        $this->assertFalse($this->mayRequest('pracuj_pl', 'https://www.pracuj.pl/praca/php;kw'), 'Saturday night is outside working hours.');

        $this->save('collection', ['collection_window_any_time' => true]);
        $this->assertTrue($this->mayRequest('pracuj_pl', 'https://www.pracuj.pl/praca/php;kw'));

        $this->save('collection', ['reset' => ['collection_window_any_time']]);
        $this->assertFalse($this->mayRequest('pracuj_pl', 'https://www.pracuj.pl/praca/php;kw'));
    }

    public function test_the_page_describes_the_new_fields_and_when_they_show(): void
    {
        $this->get(route('settings.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('timezoneUrl', '/settings/timezone')
            ->where('timezones', fn (Collection $timezones): bool => $timezones->contains('Europe/Warsaw'))
            ->where('groups.0.settings', function (Collection $settings): bool {
                $byField = $settings->keyBy('field');

                return $byField['collection_window_days']['type'] === 'weekdays'
                    && $byField['collection_window_days']['value'] === [1, 2, 3, 4, 5]
                    && $byField['collection_window_start']['type'] === 'time_of_day'
                    && $byField['collection_window_timezone']['type'] === 'timezone'
                    && $byField['collection_window_days']['visibleWhen'] === ['collection_window_any_time' => false]
                    && $byField['pracuj_pl_window_days']['visibleWhen'] === ['pracuj_pl_window_own' => true, 'pracuj_pl_window_any_time' => false]
                    && $byField['pracuj_pl_requests_per_minute']['value'] === 6;
            })
        );
    }

    public function test_the_admin_timezone_is_saved_and_the_window_follows_it_while_they_were_the_same(): void
    {
        $admin = auth()->user();
        $this->assertNotNull($admin);
        $admin->forceFill(['timezone' => 'Europe/Warsaw'])->save();
        $version = $this->policyVersion('pracuj_pl');

        $this->put(route('settings.timezone'), ['timezone' => 'Europe/Lisbon'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Europe/Lisbon', $admin->refresh()->timezone);
        $this->assertSame('Europe/Lisbon', config('sift.collection.window.timezone'));
        $this->assertSame($version + 1, $this->policyVersion('pracuj_pl'));

        $this->save('collection', ['collection_window_timezone' => 'Asia/Tokyo']);
        $this->put(route('settings.timezone'), ['timezone' => 'Europe/Berlin'])->assertSessionHasNoErrors();

        $this->assertSame('Europe/Berlin', $admin->refresh()->timezone);
        $this->assertSame('Asia/Tokyo', config('sift.collection.window.timezone'), 'A window set apart on purpose stays.');
    }

    public function test_an_unknown_timezone_is_refused_and_a_members_timezone_leaves_the_window_alone(): void
    {
        $this->put(route('settings.timezone'), ['timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');

        $window = config('sift.collection.window.timezone');
        $member = User::factory()->create(['timezone' => $window]);
        $this->actingAs($member);
        $this->put(route('settings.timezone'), ['timezone' => 'Europe/Lisbon'])->assertSessionHasNoErrors();

        $this->assertSame('Europe/Lisbon', $member->refresh()->timezone);
        $this->assertSame($window, config('sift.collection.window.timezone'));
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

    public function test_stored_settings_can_be_applied_before_an_application_key_exists(): void
    {
        // `composer install` runs `package:discover` before `key:generate` on a fresh checkout.
        DB::table('app_settings')->delete();
        $fromEnvironment = config('sift.ai.api_key');
        config(['app.key' => '']);
        $this->app->forgetInstance('encrypter');
        $this->app->forgetInstance(ApplyStoredSettings::class);

        $this->app->make(ApplyStoredSettings::class)();

        $this->assertSame($fromEnvironment, config('sift.ai.api_key'));
    }

    public function test_discord_application_id_can_be_saved_validated_and_cleared(): void
    {
        $this->save('discord', ['discord_test_mode' => false, 'discord_application_id' => '']);
        $this->assertNull(config('sift.discord.application_id'));

        $this->put(route('settings.update', 'discord'), ['discord_application_id' => 'not-an-id'])
            ->assertSessionHasErrors('discord_application_id');
        $this->put(route('settings.update', 'discord'), ['discord_application_id' => '12345'])
            ->assertSessionHasErrors('discord_application_id');

        $this->save('discord', ['discord_application_id' => '123456789012345678']);

        $stored = DB::table('app_settings')->where('key', 'sift.discord.application_id')->sole();
        $this->assertFalse((bool) $stored->is_secret);
        $this->assertSame('123456789012345678', config('sift.discord.application_id'));

        $this->get(route('settings.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups.2.settings.2.field', 'discord_application_id')
            ->where('groups.2.settings.2.value', '123456789012345678')
            ->where('groups.2.settings.2.isSet', true)
            ->where('groups.2.settings.2.origin', 'saved')
        );

        $this->save('discord', ['discord_application_id' => '']);
        $this->assertSame(0, DB::table('app_settings')->where('key', 'sift.discord.application_id')->count());
        $this->assertNull(config('sift.discord.application_id'));
    }
}
