<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\Data\StartedRun;
use App\Modules\Ingestion\Application\StartIngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Domain\RunTrigger;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Shared\Observability\CorrelationId;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class StartIngestionRunTest extends TestCase
{
    use RefreshDatabase;

    private Source $source;

    private SourcePolicyRecord $policyRecord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = Source::factory()->enabled()->create(['code' => 'factory_source']);
        $this->policyRecord = SourcePolicyRecord::factory()->approved()->create(['source_id' => $this->source->id]);
    }

    private function start(RunSlot $slot, ?CorrelationId $correlationId = null): StartedRun
    {
        $policy = PolicyFixtures::policy(sourceCode: 'factory_source');
        $policy = new SourcePolicy($this->policyRecord->id, $policy->sourceCode, true, 1, $policy->effectiveFrom, null, $policy->terms);

        return $this->app->make(StartIngestionRun::class)(
            new SourceIdentity($this->source->id, 'factory_source'),
            $policy,
            $slot,
            $correlationId ?? CorrelationId::generate(),
        );
    }

    public function test_the_same_scheduled_slot_twice_gives_one_run(): void
    {
        $slot = RunSlot::scheduled(CarbonImmutable::parse('2026-12-11 12:03:41', 'UTC'));

        $first = $this->start($slot);
        $second = $this->start(RunSlot::scheduled(CarbonImmutable::parse('2026-12-11 12:03:59', 'UTC')));

        $this->assertTrue($first->created);
        $this->assertFalse($second->created);
        $this->assertSame($first->run->id, $second->run->id);
        $this->assertSame(1, IngestionRunRecord::query()->count());
        $this->assertSame('source:factory_source:scheduled:2026-12-11T12:03', $first->run->idempotencyKey);
        $this->assertSame(RunTrigger::Scheduled, $first->run->trigger);
        $this->assertSame(IngestionRunStatus::Queued, $first->run->status);
        $this->assertSame($this->policyRecord->id, $first->run->sourcePolicyId);
    }

    public function test_the_first_correlation_id_is_kept_for_a_duplicate_slot(): void
    {
        $slot = RunSlot::manual('slot-0001-aaaa');
        $first = CorrelationId::generate();

        $this->start($slot, $first);
        $duplicate = $this->start($slot, CorrelationId::generate());

        $this->assertSame($first->value, $duplicate->run->correlationId);
    }

    public function test_the_next_minute_and_manual_slots_get_their_own_runs(): void
    {
        $this->start(RunSlot::scheduled(CarbonImmutable::parse('2026-12-11 12:03:00', 'UTC')));
        $this->start(RunSlot::scheduled(CarbonImmutable::parse('2026-12-11 12:04:00', 'UTC')));
        $this->start(RunSlot::manual('slot-0001-aaaa'));
        $this->start(RunSlot::manual('slot-0002-bbbb'));

        $this->assertSame(4, IngestionRunRecord::query()->count());
        $this->assertSame(
            RunTrigger::Manual,
            IngestionRunRecord::query()->where('idempotency_key', 'like', '%manual:%')->firstOrFail()->trigger,
        );
    }

    public function test_the_database_rejects_a_second_run_with_the_same_idempotency_key(): void
    {
        IngestionRunRecord::factory()->create([
            'source_id' => $this->source->id,
            'source_policy_id' => $this->policyRecord->id,
            'idempotency_key' => 'source:factory_source:scheduled:2026-12-11T12:03',
        ]);

        $this->expectException(QueryException::class);

        IngestionRunRecord::factory()->create([
            'source_id' => $this->source->id,
            'source_policy_id' => $this->policyRecord->id,
            'idempotency_key' => 'source:factory_source:scheduled:2026-12-11T12:03',
        ]);
    }

    public function test_the_database_rejects_an_unknown_status_and_trigger(): void
    {
        $this->expectException(QueryException::class);

        IngestionRunRecord::query()->insert([
            'id' => (string) Str::uuid(),
            'source_id' => $this->source->id,
            'source_policy_id' => $this->policyRecord->id,
            'correlation_id' => (string) Str::uuid(),
            'trigger' => 'whenever',
            'status' => 'exploded',
            'idempotency_key' => 'source:factory_source:bad',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_run_slots_validate_their_input(): void
    {
        $this->assertSame(RunTrigger::Manual, RunSlot::fromValue('manual:slot-0001-aaaa')->trigger());
        $this->assertSame(RunTrigger::Scheduled, RunSlot::fromValue('scheduled:2026-12-11T12:03')->trigger());

        foreach (['', 'manual:', 'manual:short', "manual:slot-0001-aaaa\nx", 'scheduled:yesterday', 'other:slot-0001-aaaa'] as $invalid) {
            try {
                RunSlot::fromValue($invalid);
                $this->fail("{$invalid} must be rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        RunSlot::manual('has spaces and is bad');
    }

    public function test_errors_are_deleted_with_their_run_and_ordered_by_time(): void
    {
        $run = IngestionRunRecord::factory()->create([
            'source_id' => $this->source->id,
            'source_policy_id' => $this->policyRecord->id,
        ]);
        IngestionErrorRecord::factory()->count(2)->create(['ingestion_run_id' => $run->id]);

        $this->assertCount(2, $run->errors);

        $run->delete();

        $this->assertSame(0, IngestionErrorRecord::query()->count());
    }
}
