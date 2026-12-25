<?php

namespace Tests\Feature\Operations;

use App\Models\User;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Sources\Domain\CircuitBreaker;
use App\Modules\Sources\Domain\CircuitState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CapturesLogs;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class CircuitAndMetricsTest extends TestCase
{
    use CapturesLogs, OperatesSources, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:30');
        $this->seedSources();
    }

    public function test_circuit_reset_endpoint_requires_admin_authentication_and_authorization(): void
    {
        $this->post(route('operations.sources.circuit.reset', 'fake_source'))
            ->assertRedirect(route('login'));

        config(['sift.admin.email' => self::ADMIN_EMAIL]);
        $this->actingAs(User::factory()->create(['email' => 'not-admin@sift.test']));

        $this->post(route('operations.sources.circuit.reset', 'fake_source'))
            ->assertForbidden();
    }

    public function test_open_circuit_and_adapter_metrics_surface_on_operations_pages_and_admin_can_reset(): void
    {
        $this->captureLogs();
        $this->signInAsAdmin();

        $source = $this->source('fake_source');
        $source->forceFill([
            'health_status' => 'incident',
            'circuit_state' => CircuitState::Open,
            'circuit_opened_at' => '2026-12-11 11:50:00+00',
            'circuit_reason' => CircuitBreaker::REASON_ACCESS_BLOCKED,
            'circuit_cooldown_seconds' => null,
            'consecutive_failed_runs' => 1,
        ])->save();

        $complete = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 11:30:00', [
            'metrics' => ['discovery_complete' => true, 'parse_failures' => 0],
        ]);
        $failed = $this->runOf('fake_source', IngestionRunStatus::Partial, '2026-12-11 11:50:00', [
            'metrics' => ['discovery_complete' => false, 'parse_failures' => 3],
        ]);
        QuarantinedRecord::factory()->create([
            'source_id' => $source->id,
            'ingestion_run_id' => $failed->id,
        ]);

        $this->get(route('operations.sources.show', 'fake_source'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('source.state', 'blocked')
                ->where('source.incidentOpen', true)
                ->where('source.circuit.state', 'open')
                ->where('source.circuit.reason', CircuitBreaker::REASON_ACCESS_BLOCKED)
                ->where('source.circuit.cooldownEndsAt', '2026-12-11T12:50:00Z')
                ->where('source.circuit.failureStreak', 1)
                ->where('source.circuit.resetAllowed', true)
                ->where('source.metrics.recentRunsTotal', 2)
                ->where('source.metrics.recentRunsSucceeded', 1)
                ->where('source.metrics.recentParseFailures', 3)
                ->where('source.metrics.openQuarantineCount', 1)
                ->where('source.metrics.lastCompleteRunAt', '2026-12-11T11:30:00Z')
            );

        $this->post(route('operations.sources.circuit.reset', 'fake_source'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $source->refresh();
        $this->assertSame(CircuitState::Closed, $source->circuit_state);
        $this->assertNull($source->circuit_reason);
        $this->assertSame('unknown', $source->health_status);
        $this->assertCount(1, $this->capturedRecords('operations.source.circuit_reset'));
        $this->post(route('operations.sources.circuit.reset', 'no_such_source'))->assertNotFound();
    }
}
