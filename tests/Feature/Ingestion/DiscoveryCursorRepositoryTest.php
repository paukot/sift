<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\Contracts\DiscoveryCursorRepository;
use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Application\Data\DiscoveryState;
use App\Modules\Ingestion\Application\PlanFetchTasks;
use App\Modules\Ingestion\Domain\DiscoveryCursorConflict;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\SourceCursorRecord;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FrozenClock;
use Tests\TestCase;

class DiscoveryCursorRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private Source $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 12:00:00'));
        $this->source = Source::factory()->create();
    }

    private function repository(): DiscoveryCursorRepository
    {
        return $this->app->make(DiscoveryCursorRepository::class);
    }

    private function state(int $version, ?string $position = null, int $pages = 0): DiscoveryState
    {
        return DiscoveryState::at($this->source->id, new DiscoveryCursor($position, $pages), 'run-a', false, ['pages' => $pages, 'finished' => false], 'adapter-1', null, $version);
    }

    public function test_a_source_without_a_row_has_a_fresh_state_at_version_zero(): void
    {
        $state = $this->repository()->find($this->source->id);

        $this->assertSame(0, $state->version);
        $this->assertTrue($state->cursor()->isInitial());
        $this->assertFalse($state->isMidPass());
        $this->assertNull($state->runId);
    }

    public function test_the_first_save_inserts_and_every_save_raises_the_version(): void
    {
        $first = $this->repository()->save($this->state(0, 'p2', 1));
        $second = $this->repository()->save($this->state($first->version, 'p3', 2));

        $this->assertSame(1, $first->version);
        $this->assertSame(2, $second->version);
        $this->assertSame(1, SourceCursorRecord::query()->count());

        $stored = $this->repository()->find($this->source->id);
        $this->assertSame('p3', $stored->position);
        $this->assertSame(2, $stored->pagesFetched);
        $this->assertSame('run-a', $stored->runId);
        $this->assertSame('adapter-1', $stored->adapterVersion);
        $this->assertSame(['pages' => 2, 'finished' => false], $stored->progress);
        $this->assertTrue($stored->isMidPass());
        $this->assertSame(2, $stored->version);
    }

    public function test_a_stale_version_cannot_overwrite_newer_state(): void
    {
        $first = $this->repository()->save($this->state(0, 'p2', 1));
        $this->repository()->save($this->state($first->version, 'p3', 2));

        try {
            $this->repository()->save($this->state($first->version, 'stale', 9));
            $this->fail('A write at an old version must be rejected.');
        } catch (DiscoveryCursorConflict $conflict) {
            $this->assertStringContainsString('version 1', $conflict->getMessage());
        }

        $this->assertSame('p3', $this->repository()->find($this->source->id)->position);
    }

    public function test_a_second_first_write_is_a_conflict(): void
    {
        $this->repository()->save($this->state(0, 'p2', 1));

        $this->expectException(DiscoveryCursorConflict::class);

        $this->repository()->save($this->state(0, 'other', 1));
    }

    public function test_the_last_success_time_round_trips_in_utc(): void
    {
        $saved = $this->repository()->save(DiscoveryState::at($this->source->id, DiscoveryCursor::initial(), 'run-a', true, [], 'adapter-1', new DateTimeImmutable('2026-12-11T12:30:00Z'), 0));

        $stored = $this->repository()->find($this->source->id);

        $this->assertSame(1, $saved->version);
        $this->assertTrue($stored->completed);
        $this->assertSame('2026-12-11T12:30:00+00:00', $stored->lastSuccessAt?->format('c'));
        $this->assertFalse($stored->isMidPass());
    }

    public function test_one_cursor_per_source_and_kind_is_enforced_by_the_database(): void
    {
        $this->repository()->save($this->state(0));

        $this->expectException(QueryException::class);

        SourceCursorRecord::query()->create(['source_id' => $this->source->id, 'kind' => 'discovery', 'value' => [], 'version' => 1]);
    }

    public function test_the_fetch_task_seam_is_bound_to_the_planner(): void
    {
        $this->assertInstanceOf(PlanFetchTasks::class, $this->app->make(DispatchesFetchTasks::class));
    }

    public function test_the_seen_registry_adds_ids_once_lists_them_and_clears_per_run(): void
    {
        $registry = $this->app->make(SeenListingRegistry::class);
        $run = IngestionRunRecord::factory()->create();
        $other = IngestionRunRecord::factory()->create();

        $registry->remember($run->id, ['b', 'a', 'a']);
        $registry->remember($run->id, ['c', 'a']);
        $registry->remember($other->id, ['z']);

        $this->assertSame(3, $registry->count($run->id));
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($registry->externalIds($run->id), false));

        $registry->clear($run->id);

        $this->assertSame(0, $registry->count($run->id));
        $this->assertSame(1, $registry->count($other->id));
    }

    public function test_the_seen_registry_handles_more_ids_than_one_insert_chunk(): void
    {
        $registry = $this->app->make(SeenListingRegistry::class);
        $run = IngestionRunRecord::factory()->create();
        $ids = array_map(fn (int $number): string => 'offer-'.$number, range(1, 2500));

        $registry->remember($run->id, $ids);

        $this->assertSame(2500, $registry->count($run->id));
        $this->assertSame(2500, count(iterator_to_array($registry->externalIds($run->id), false)));
    }
}
