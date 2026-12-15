<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\OperatesSources;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class PublishSourcePolicyCommandTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private const BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:00');
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{int, string}
     */
    private function publishPolicy(array $parameters): array
    {
        $exitCode = Artisan::call('sources:publish-policy', $parameters);

        return [$exitCode, Artisan::output()];
    }

    private function versionsOf(string $code): int
    {
        return SourcePolicyRecord::query()->whereHas('source', fn ($query) => $query->where('code', $code))->count();
    }

    /**
     * What a database seeded before the polling window existed looks like: the
     * migration left every version without one.
     */
    private function dropEveryPollingWindow(): void
    {
        DB::table('source_policies')->update(['polling_window' => null]);
    }

    public function test_it_publishes_nothing_when_the_policies_already_match_the_catalog(): void
    {
        $this->seedSources();
        $before = SourcePolicyRecord::query()->count();

        [$exitCode, $output] = $this->publishPolicy(['--all' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Nothing to publish.', $output);
        $this->assertStringContainsString('unchanged (version 1)', $output);
        $this->assertSame($before, SourcePolicyRecord::query()->count());
    }

    public function test_it_publishes_a_new_immutable_version_when_the_catalog_differs_and_then_stays_idle(): void
    {
        $this->seedSources();
        $this->dropEveryPollingWindow();

        [$exitCode, $output] = $this->publishPolicy(['--all' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Published 5 policy versions.', $output);

        foreach (self::BOARDS as $code) {
            $this->assertStringContainsString($code, $output);
            $this->assertSame(2, $this->versionsOf($code), $code);

            $policy = $this->app->make(GetEffectivePolicy::class)($code);
            $this->assertNotNull($policy);
            $this->assertSame(2, $policy->version);
            $this->assertSame('Mon-Fri 08:00-18:00 Europe/Warsaw', $policy->terms->pollingWindow?->describe());
            $expectedStatus = in_array($code, ['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol'], true)
                ? SourcePolicyStatus::Restricted
                : SourcePolicyStatus::Reviewing;
            $this->assertSame($expectedStatus, $policy->terms->status);
        }

        $this->assertStringContainsString('polling window none -> Mon-Fri 08:00-18:00 Europe/Warsaw', $output);
        $this->assertStringContainsString('fake_source', $output);
        $this->assertSame(1, $this->versionsOf('fake_source'), 'The fake source has no window, so it is unchanged.');
        $this->assertSame(1, SourcePolicyRecord::query()->whereHas('source', fn ($query) => $query->where('code', 'bulldogjob'))->whereNull('effective_to')->count());

        $first = SourcePolicyRecord::query()->whereHas('source', fn ($query) => $query->where('code', 'bulldogjob'))->where('version', 1)->sole();
        $this->assertNull($first->polling_window, 'The earlier version is left as it was.');
        $this->assertNotNull($first->effective_to);

        [$secondExit, $secondOutput] = $this->publishPolicy(['--all' => true]);

        $this->assertSame(0, $secondExit);
        $this->assertStringContainsString('Nothing to publish.', $secondOutput);
        $this->assertSame(2, $this->versionsOf('bulldogjob'));
    }

    public function test_it_reports_what_changed_in_the_policy(): void
    {
        $this->seedSources();
        $this->app->make(PublishSourcePolicyVersion::class)('just_join_it', PolicyFixtures::terms(
            status: SourcePolicyStatus::Approved,
            allowedHosts: ['justjoin.it', 'old.justjoin.test'],
            allowedPaths: [],
            forbiddenPaths: ['/api/', '/legacy/'],
            requestsPerMinute: 30,
            maxConcurrency: 2,
        ));

        [$exitCode, $output] = $this->publishPolicy(['source' => 'just_join_it']);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('published version 3', $output);
        $this->assertStringContainsString('status APPROVED -> RESTRICTED', $output);
        $this->assertStringContainsString('polling window none -> Mon-Fri 08:00-18:00 Europe/Warsaw', $output);
        $this->assertStringContainsString('rate 30 -> 2 requests per minute', $output);
        $this->assertStringContainsString('concurrency 2 -> 1', $output);
        $this->assertStringContainsString('allowed host added: public.justjoin.com', $output);
        $this->assertStringContainsString('allowed host removed: old.justjoin.test', $output);
        $this->assertStringContainsString('allowed path added: justjoin.it /sitemaps/active-jobs.xml', $output);
        $this->assertStringContainsString('forbidden path removed: /legacy/', $output);
        $this->assertStringContainsString('forbidden path added: /profile', $output);
    }

    public function test_it_handles_one_source_and_leaves_the_others_alone(): void
    {
        $this->seedSources();
        $this->dropEveryPollingWindow();

        [$exitCode] = $this->publishPolicy(['source' => 'pracuj_pl']);

        $this->assertSame(0, $exitCode);
        $this->assertSame(2, $this->versionsOf('pracuj_pl'));
        $this->assertSame(1, $this->versionsOf('bulldogjob'));
    }

    public function test_it_never_changes_the_kill_switch(): void
    {
        $this->seedSources();
        $this->dropEveryPollingWindow();
        $this->app->make(SetSourceEnabled::class)('fake_source', false);
        Source::query()->where('code', 'bulldogjob')->update(['enabled' => true]);

        $this->publishPolicy(['--all' => true]);

        $this->assertFalse(Source::query()->where('code', 'fake_source')->sole()->enabled);
        $this->assertTrue(Source::query()->where('code', 'bulldogjob')->sole()->enabled);
    }

    public function test_an_unknown_source_fails_and_changes_nothing(): void
    {
        $this->seedSources();
        $before = SourcePolicyRecord::query()->count();

        [$exitCode, $output] = $this->publishPolicy(['source' => 'no_such_board']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('No source is registered with code "no_such_board".', $output);
        $this->assertSame($before, SourcePolicyRecord::query()->count());
    }

    public function test_a_source_that_was_never_seeded_fails_with_a_hint(): void
    {
        [$exitCode, $output] = $this->publishPolicy(['source' => 'pracuj_pl']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('not in the database', $output);
        $this->assertSame(0, SourcePolicyRecord::query()->count());
    }

    public function test_it_needs_a_source_or_all_but_not_both(): void
    {
        $this->seedSources();

        [$neither] = $this->publishPolicy([]);
        [$both] = $this->publishPolicy(['source' => 'pracuj_pl', '--all' => true]);

        $this->assertSame(2, $neither);
        $this->assertSame(2, $both);
    }

    public function test_it_works_outside_local_and_testing_where_the_seeder_keeps_existing_policies(): void
    {
        $this->app['env'] = 'production';
        $this->seedSources();
        $this->dropEveryPollingWindow();
        $this->seedSources();

        $this->assertSame(1, $this->versionsOf('pracuj_pl'), 'The seeder must not replace an existing policy here.');

        [$exitCode] = $this->publishPolicy(['--all' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(2, $this->versionsOf('pracuj_pl'));
        $this->assertSame(0, Source::query()->where('code', 'fake_source')->count());
    }
}
