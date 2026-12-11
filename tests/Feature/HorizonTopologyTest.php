<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Queue\QueueName;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HorizonTopologyTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_name_enum_lists_the_ten_documented_queues(): void
    {
        $this->assertSame(
            ['poll', 'fetch', 'browser', 'normalize', 'deduplicate', 'match', 'ai', 'notifications', 'analytics', 'maintenance'],
            QueueName::values(),
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function horizonEnvironments(): array
    {
        return ['production' => ['production'], 'local' => ['local']];
    }

    #[DataProvider('horizonEnvironments')]
    public function test_supervisors_cover_every_queue_exactly_once(string $environment): void
    {
        $supervisors = array_keys(config('horizon.environments.'.$environment));
        $queues = [];

        foreach ($supervisors as $supervisor) {
            $this->assertNotNull(config('horizon.defaults.'.$supervisor), "Supervisor {$supervisor} has no defaults.");

            foreach (config('horizon.defaults.'.$supervisor.'.queue') as $queue) {
                $queues[] = $queue;
            }
        }

        $this->assertEqualsCanonicalizing(QueueName::values(), $queues);
        $this->assertCount(count(QueueName::cases()), array_unique($queues), 'A queue is served by two supervisors.');
    }

    public function test_the_browser_queue_runs_alone_with_a_single_process(): void
    {
        $this->assertSame(['browser'], config('horizon.defaults.browser.queue'));
        $this->assertSame(1, config('horizon.environments.production.browser.maxProcesses'));
        $this->assertSame(1, config('horizon.environments.local.browser.maxProcesses'));
    }

    public function test_horizon_timeouts_stay_below_the_redis_retry_after(): void
    {
        $retryAfter = config('queue.connections.redis.retry_after');

        foreach (config('horizon.defaults') as $name => $supervisor) {
            $this->assertLessThan($retryAfter, $supervisor['timeout'], "Supervisor {$name} can outlive retry_after.");
        }
    }

    public function test_guests_cannot_open_the_horizon_dashboard(): void
    {
        $this->get('/horizon')->assertRedirect(route('login'));
        $this->get('/horizon/api/stats')->assertRedirect(route('login'));
    }

    public function test_the_gate_denies_guests_and_other_users_and_admits_the_owner(): void
    {
        config(['sift.owner.email' => 'owner@example.test']);

        $owner = User::factory()->owner()->create(['email' => 'Owner@Example.test']);
        $stranger = User::factory()->create(['email' => 'stranger@example.test']);

        $this->assertFalse(Gate::forUser(null)->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser($stranger)->allows('viewHorizon'));
        $this->assertTrue(Gate::forUser($owner)->allows('viewHorizon'));
    }

    public function test_a_signed_in_user_other_than_the_owner_is_denied_in_the_local_environment(): void
    {
        config(['sift.owner.email' => 'owner@example.test']);
        $this->app['env'] = 'local';

        $stranger = User::factory()->create(['email' => 'stranger@example.test']);

        $this->actingAs($stranger)->get('/horizon')->assertForbidden();
    }

    public function test_the_owner_can_open_the_horizon_dashboard(): void
    {
        config(['sift.owner.email' => 'owner@example.test']);
        $owner = User::factory()->owner()->create(['email' => 'owner@example.test']);

        $this->actingAs($owner)->get('/horizon')->assertOk();
    }

    public function test_horizon_metrics_are_snapshotted_every_five_minutes(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'horizon:snapshot'));

        $this->assertSame('*/5 * * * *', $events->sole()->expression);
    }
}
