<?php

namespace Tests\Feature\Operations;

use App\Models\User;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Operations\Application\SourceHealthOverviewQuery;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\OperatesSources;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class SourceHealthPagesTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private const NOW = '2026-12-11 12:00:30';

    private const REAL_BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt(self::NOW);
        $this->seedSources();
    }

    public function test_guests_are_redirected_to_login_from_every_operations_page(): void
    {
        $this->get(route('operations.sources.index'))->assertRedirect(route('login'));
        $this->get(route('operations.sources.show', 'fake_source'))->assertRedirect(route('login'));
        $this->patch(route('operations.sources.enabled.update', 'fake_source'), ['enabled' => false])->assertRedirect(route('login'));
        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertRedirect(route('login'));
    }

    public function test_a_signed_in_user_who_is_not_the_admin_is_forbidden(): void
    {
        config(['sift.admin.email' => self::ADMIN_EMAIL]);
        $this->actingAs(User::factory()->create(['email' => 'someone@sift.test']));

        $this->get(route('operations.sources.index'))->assertForbidden();
        $this->get(route('operations.sources.show', 'fake_source'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('mySearch')
            ->missing('counts')
            ->missing('listingCounts')
            ->missing('openQuarantineCount')
        );
    }

    public function test_the_index_lists_every_seeded_source_and_the_real_boards_are_disabled_and_cannot_be_enabled_or_run(): void
    {
        $this->signInAsAdmin();

        $this->get(route('operations.sources.index'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $page->component('Operations/Sources/Index')->has('sources', 6);

                foreach (self::REAL_BOARDS as $code) {
                    $page->where('sources', function ($sources) use ($code): bool {
                        $row = $this->rowOf($sources, $code);

                        return $row['enabled'] === false
                            && $row['state'] === 'disabled'
                            && $row['policy']['status'] === 'APPROVED'
                            && $row['policy']['version'] === 1
                            && $row['lastAttemptedRun'] === null
                            && $row['enable']['allowed'] === true
                            && $row['run']['allowed'] === false
                            && $row['urls']['enabled'] === "/operations/sources/{$code}/enabled";
                    });
                }

                $page->where('counts', [
                    'total' => 6, 'healthy' => 0, 'degraded' => 0, 'blocked' => 0, 'disabled' => 5, 'neverRun' => 1,
                ]);
            });
    }

    public function test_a_fake_source_that_never_ran_is_never_run_and_may_be_run_now(): void
    {
        $this->signInAsAdmin();

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'fake_source');

                    return $row['state'] === 'never_run'
                        && $row['enabled'] === true
                        && $row['policy']['status'] === 'APPROVED'
                        && $row['policy']['reviewState'] === 'current'
                        && $row['run'] === ['allowed' => true, 'reason' => null, 'availableAt' => null]
                        && $row['enable']['allowed'] === true;
                })
            );
    }

    public function test_a_recent_succeeded_run_makes_the_fake_source_healthy_and_shows_its_counts(): void
    {
        $this->signInAsAdmin();
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:02', [
            'discovered_count' => 3,
            'requests_count' => 0,
            'adapter_version' => 'fake-1',
        ]);

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'fake_source');

                    return $row['state'] === 'healthy'
                        && $row['lastSucceededAt'] === '2026-12-11T12:00:02Z'
                        && $row['lastAttemptedRun']['status'] === 'succeeded'
                        && $row['lastAttemptedRun']['counts']['discovered'] === 3
                        && $row['lastAttemptedRun']['counts']['requests'] === 0
                        && $row['lastAttemptedRun']['adapterVersion'] === 'fake-1'
                        && $row['lastAttemptedRun']['finishedAt'] === '2026-12-11T12:00:02Z';
                })
                ->where('counts.healthy', 1)
            );
    }

    public function test_a_success_older_than_twice_the_interval_makes_the_source_degraded(): void
    {
        $this->signInAsAdmin();
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 11:57:00');

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'fake_source')['state'] === 'degraded')
            );
    }

    public function test_an_enabled_board_under_review_is_blocked_with_zero_requests(): void
    {
        $this->signInAsAdmin();
        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );
        Source::query()->where('code', 'pracuj_pl')->update(['enabled' => true]);
        $this->runOf('pracuj_pl', IngestionRunStatus::Blocked, '2026-12-11 12:00:01', ['requests_count' => 0]);

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'pracuj_pl');

                    return $row['state'] === 'blocked'
                        && $row['lastAttemptedRun']['status'] === 'blocked'
                        && $row['lastAttemptedRun']['counts']['requests'] === 0
                        && $row['run']['allowed'] === false;
                })
            );
    }

    public function test_a_queued_run_is_shown_as_in_progress_without_changing_the_health_state(): void
    {
        $this->signInAsAdmin();
        $this->runOf('fake_source', IngestionRunStatus::Queued, '2026-12-11 12:00:20');

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'fake_source');

                    return $row['state'] === 'never_run'
                        && $row['lastAttemptedRun']['status'] === 'queued'
                        && $row['lastAttemptedRun']['inProgress'] === true;
                })
            );
    }

    public function test_the_index_query_count_does_not_grow_with_sources_or_runs(): void
    {
        $this->signInAsAdmin();

        $baseline = $this->queryCountOfOverview();

        foreach (Source::factory()->count(4)->create() as $extraSource) {
            SourcePolicyRecord::factory()->create(['source_id' => $extraSource->id]);
        }

        foreach (['fake_source', 'no_fluff_jobs'] as $code) {
            for ($minute = 0; $minute < 15; $minute++) {
                $this->runOf($code, IngestionRunStatus::Succeeded, '2026-12-11 11:'.str_pad((string) $minute, 2, '0', STR_PAD_LEFT).':00');
            }
        }

        $this->assertSame($baseline, $this->queryCountOfOverview());
        // Five for the page, one for the saved settings every request reads.
        $this->assertLessThanOrEqual(6, $baseline);
        $this->assertCount(10, app(SourceHealthOverviewQuery::class)()->rows);
    }

    public function test_the_dashboard_shows_the_health_counts(): void
    {
        $this->signInAsAdmin();
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:02');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('counts', ['total' => 6, 'healthy' => 1, 'degraded' => 0, 'blocked' => 0, 'disabled' => 5, 'neverRun' => 0])
            );
    }

    public function test_the_shared_props_carry_server_built_urls_and_the_admin_timezone(): void
    {
        $admin = $this->signInAsAdmin();
        $admin->forceFill(['timezone' => 'Europe/Warsaw'])->save();

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('nav', [
                    'dashboard' => '/',
                    'sources' => '/operations/sources',
                    'feed' => '/feed',
                    'applications' => '/applications', 'applicationKit' => '/applications/kit',
                    'analytics' => '/analytics',
                    'duplicates' => '/duplicates',
                    'listings' => '/listings',
                    'presets' => '/presets',
                    'notifications' => '/notifications',
                    'summaries' => '/summaries',
                    'quarantine' => '/operations/quarantine',
                    'settings' => '/settings',
                    'blockedCompanies' => '/settings/blocked-companies',
                    'people' => '/people',
                    'account' => '/account',
                    'logout' => '/logout',
                    'login' => '/login',
                ])
                ->where('auth.user.timezone', 'Europe/Warsaw')
            );
    }

    public function test_the_show_page_has_the_policy_runs_and_errors_of_the_source(): void
    {
        $this->signInAsAdmin();
        $failed = $this->runOf('fake_source', IngestionRunStatus::Failed, '2026-12-11 12:00:10', ['error_count' => 1]);
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:02');
        IngestionErrorRecord::factory()->create([
            'ingestion_run_id' => $failed->id,
            'failure_category' => 'retryable_transport',
            'code' => 'timeout',
            'message' => 'The source did not answer in time.',
            'retryable' => true,
            'occurred_at' => '2026-12-11 12:00:09',
        ]);

        $this->get(route('operations.sources.show', 'fake_source'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Operations/Sources/Show')
                ->where('source.code', 'fake_source')
                ->where('source.state', 'degraded')
                ->where('policy.status', 'APPROVED')
                ->where('policy.version', 1)
                ->where('policy.automatedAccessAllowed', true)
                ->where('runs.items.0.id', $failed->id)
                ->where('runs.items.0.status', 'failed')
                ->where('runs.items.1.status', 'succeeded')
                ->where('runs.pagination.nextUrl', null)
                ->where('recentErrors.0.runId', $failed->id)
                ->where('recentErrors.0.failureCategory', 'retryable_transport')
                ->where('recentErrors.0.retryable', true)
                ->where('recentErrors.0.message', 'The source did not answer in time.')
            );
    }

    public function test_run_history_is_paged_by_cursor_and_never_loaded_in_full(): void
    {
        $this->signInAsAdmin();

        for ($minute = 10; $minute < 22; $minute++) {
            $this->runOf('fake_source', IngestionRunStatus::Succeeded, "2026-12-11 11:{$minute}:00");
        }

        $firstPage = $this->get(route('operations.sources.show', ['sourceCode' => 'fake_source', 'per_page' => 10]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('runs.items', 10)
                ->where('runs.pagination.perPage', 10)
                ->where('runs.pagination.total', null)
                ->where('runs.pagination.previousUrl', null)
                ->whereNot('runs.pagination.nextUrl', null)
            );

        $nextUrl = $this->nextUrlOf($firstPage);
        $firstIds = $this->runIdsOf($firstPage);

        $secondPage = $this->get($nextUrl)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('runs.items', 2)
                ->whereNot('runs.pagination.previousUrl', null)
            );

        $secondIds = $this->runIdsOf($secondPage);

        $this->assertSame([], array_intersect($firstIds, $secondIds));
        $this->assertSame(
            IngestionRunRecord::query()->orderByDesc('created_at')->orderByDesc('id')->limit(12)->pluck('id')->all(),
            [...$firstIds, ...$secondIds],
        );
    }

    public function test_the_page_size_is_validated_and_capped(): void
    {
        $this->signInAsAdmin();

        foreach ([500, 0, 7] as $size) {
            $this->get(route('operations.sources.show', ['sourceCode' => 'fake_source', 'per_page' => $size]))
                ->assertSessionHasErrors('per_page');
        }
    }

    public function test_an_unknown_source_or_a_malformed_code_is_not_found(): void
    {
        $this->signInAsAdmin();

        $this->get(route('operations.sources.show', 'no_such_board'))->assertNotFound();
        $this->get('/operations/sources/Bad-Code')->assertNotFound();
    }

    /**
     * @return array<string, mixed>
     */
    private function rowOf(mixed $sources, string $code): array
    {
        $sources = $sources instanceof Collection ? $sources->all() : $sources;
        $this->assertIsArray($sources);

        foreach ($sources as $row) {
            if (is_array($row) && ($row['code'] ?? null) === $code) {
                return $row;
            }
        }

        $this->fail("The page has no source row for {$code}.");
    }

    /**
     * The `runs` prop of an Inertia page response.
     *
     * @param  TestResponse<Response>  $response
     * @return array<array-key, mixed>
     */
    private function runsOf(TestResponse $response): array
    {
        $page = $response->viewData('page');
        $this->assertIsArray($page);
        $this->assertIsArray($page['props']);
        $this->assertIsArray($page['props']['runs']);

        return $page['props']['runs'];
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function nextUrlOf(TestResponse $response): string
    {
        $nextUrl = $this->runsOf($response)['pagination']['nextUrl'];
        $this->assertIsString($nextUrl);

        return $nextUrl;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    private function runIdsOf(TestResponse $response): array
    {
        $items = $this->runsOf($response)['items'];
        $this->assertIsArray($items);

        $ids = [];

        foreach ($items as $run) {
            $this->assertIsArray($run);
            $this->assertIsString($run['id']);
            $ids[] = $run['id'];
        }

        return $ids;
    }

    private function queryCountOfOverview(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->get(route('operations.sources.index'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        return count(array_filter(
            $queries,
            static fn (array $query): bool => ! str_contains($query['query'], 'users')
                && ! str_contains($query['query'], 'sessions'),
        ));
    }
}
