<?php

namespace Tests\Feature;

use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

/**
 * Phase 1 exit gate: a fake source runs through the scheduler and the queue and
 * the operations UI shows a successful run, without any internet access. The
 * five real boards stay disabled under review and receive zero requests.
 */
class Phase1ExitGateTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const NOW = '2026-12-11 12:00:00';

    private const REAL_BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt(self::NOW);
        $this->seedSources();
        Http::fake();
    }

    public function test_the_fake_source_runs_through_scheduler_and_queue_and_the_operations_page_shows_it_healthy(): void
    {
        $this->command('sources:schedule')->expectsOutputToContain('fake_source')->assertSuccessful();

        $run = IngestionRunRecord::query()->sole();
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame('scheduled', $run->trigger->value);
        $this->assertSame(3, $run->discovered_count);
        $this->assertSame(0, $run->requests_count);
        $this->assertSame($this->source('fake_source')->id, $run->source_id);

        $this->signInAsOwner();

        $this->get(route('operations.sources.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Operations/Sources/Index')
                ->where('counts', ['total' => 6, 'healthy' => 1, 'degraded' => 0, 'blocked' => 0, 'disabled' => 5, 'neverRun' => 0])
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'fake_source');

                    return $row['state'] === 'healthy'
                        && $row['enabled'] === true
                        && $row['policy']['status'] === 'APPROVED'
                        && $row['lastSucceededAt'] === '2026-12-11T12:00:00Z'
                        && $row['lastAttemptedRun']['status'] === 'succeeded'
                        && $row['lastAttemptedRun']['trigger'] === 'scheduled'
                        && $row['lastAttemptedRun']['counts']['discovered'] === 3
                        && $row['lastAttemptedRun']['counts']['requests'] === 0
                        && $row['lastAttemptedRun']['counts']['errors'] === 0;
                })
            );

        $this->get(route('operations.sources.show', 'fake_source'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Operations/Sources/Show')
                ->where('source.state', 'healthy')
                ->where('runs.items.0.id', $run->id)
                ->where('runs.items.0.status', 'succeeded')
                ->where('runs.items.0.counts.discovered', 3)
                ->where('recentErrors', [])
            );

        Http::assertNothingSent();
    }

    public function test_the_five_real_boards_stay_disabled_and_receive_zero_requests_through_the_whole_flow(): void
    {
        $this->command('sources:schedule')->assertSuccessful();

        foreach (self::REAL_BOARDS as $code) {
            $this->command('sources:poll', ['code' => $code, '--now' => true])
                ->assertFailed();
        }

        Http::assertNothingSent();
        $this->assertSame(0, (int) IngestionRunRecord::query()->whereIn('source_id', $this->realBoardIds())->sum('requests_count'));
        $statusesBySourceId = IngestionRunRecord::query()
            ->whereIn('source_id', $this->realBoardIds())
            ->get()
            ->mapWithKeys(fn (IngestionRunRecord $run): array => [(string) $run->source_id => $run->status])
            ->all();
        $idsByCode = Source::query()
            ->whereIn('code', self::REAL_BOARDS)
            ->pluck('id', 'code')
            ->all();

        $this->assertSame(
            [
                'no_fluff_jobs' => IngestionRunStatus::Cancelled,
                'just_join_it' => IngestionRunStatus::Cancelled,
                'the_protocol' => IngestionRunStatus::Cancelled,
                'bulldogjob' => IngestionRunStatus::Cancelled,
                'pracuj_pl' => IngestionRunStatus::Blocked,
            ],
            collect(self::REAL_BOARDS)->mapWithKeys(fn (string $code): array => [$code => $statusesBySourceId[(string) ($idsByCode[$code] ?? '')] ?? null])->all(),
        );

        $this->signInAsOwner();

        $this->get(route('operations.sources.index'))
            ->assertInertia(function (AssertableInertia $page): void {
                $page->where('counts.healthy', 1)->where('counts.disabled', 5);

                foreach (self::REAL_BOARDS as $code) {
                    $page->where('sources', function ($sources) use ($code): bool {
                        $row = $this->rowOf($sources, $code);
                        $isRestricted = in_array($code, ['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol'], true);
                        $expectedStatus = $isRestricted ? 'RESTRICTED' : 'REVIEWING';
                        $expectedRunStatus = $isRestricted ? 'cancelled' : 'blocked';

                        return $row['enabled'] === false
                            && $row['state'] === 'disabled'
                            && $row['policy']['status'] === $expectedStatus
                            && $row['lastAttemptedRun']['status'] === $expectedRunStatus
                            && $row['lastAttemptedRun']['counts']['requests'] === 0;
                    });
                }
            });
    }

    /**
     * @return array<int, string>
     */
    private function realBoardIds(): array
    {
        return Source::query()->whereIn('code', self::REAL_BOARDS)->pluck('id')->map(fn (mixed $id): string => (string) $id)->values()->all();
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
}
