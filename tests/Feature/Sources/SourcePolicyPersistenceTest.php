<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourceCannotBeEnabled;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Domain\UnknownSource;
use App\Modules\Sources\Infrastructure\Models\ImmutablePolicyVersion;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Shared\Clock\Clock;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class SourcePolicyPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
    }

    public function test_the_database_allows_at_most_one_open_version_per_source(): void
    {
        $source = Source::factory()->create();
        SourcePolicyRecord::factory()->for($source)->create();

        $this->expectException(QueryException::class);

        SourcePolicyRecord::factory()->for($source)->version(2)->create();
    }

    public function test_a_closed_version_does_not_block_a_new_open_version(): void
    {
        $source = Source::factory()->create();
        SourcePolicyRecord::factory()->for($source)->closedAt('2026-12-12 00:00:00+00')->create();
        SourcePolicyRecord::factory()->for($source)->version(2)->create();

        $this->assertSame(1, SourcePolicyRecord::query()->where('source_id', $source->id)->whereNull('effective_to')->count());
    }

    public function test_the_database_rejects_a_duplicate_version_number_for_a_source(): void
    {
        $source = Source::factory()->create();
        SourcePolicyRecord::factory()->for($source)->closedAt('2026-12-12 00:00:00+00')->create();

        $this->expectException(QueryException::class);

        SourcePolicyRecord::factory()->for($source)->create();
    }

    public function test_a_published_version_cannot_be_updated(): void
    {
        $record = SourcePolicyRecord::factory()->create();
        $record->requests_per_minute = 60;

        try {
            $record->save();
            $this->fail('The update should have been rejected.');
        } catch (ImmutablePolicyVersion) {
            $this->assertSame(2, SourcePolicyRecord::query()->findOrFail($record->id)->requests_per_minute);
        }
    }

    public function test_changing_the_status_together_with_effective_to_is_still_rejected(): void
    {
        $record = SourcePolicyRecord::factory()->create();
        $record->status = SourcePolicyStatus::Approved;
        $record->effective_to = CarbonImmutable::parse('2026-12-12T00:00:00Z');

        $this->expectException(ImmutablePolicyVersion::class);

        $record->save();
    }

    public function test_a_version_can_be_closed_once_and_not_changed_afterwards(): void
    {
        $record = SourcePolicyRecord::factory()->create();

        $record->effective_to = CarbonImmutable::parse('2026-12-12T00:00:00Z');
        $record->save();

        $this->assertNotNull($record->fresh()?->effective_to);

        $closed = SourcePolicyRecord::query()->findOrFail($record->id);
        $closed->effective_to = CarbonImmutable::parse('2026-12-13T00:00:00Z');

        $this->expectException(ImmutablePolicyVersion::class);

        $closed->save();
    }

    public function test_a_published_version_cannot_be_deleted(): void
    {
        $record = SourcePolicyRecord::factory()->create();

        $this->expectException(ImmutablePolicyVersion::class);

        $record->delete();
    }

    public function test_publishing_the_first_version_stores_it_and_mirrors_its_status_on_the_source(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);

        $policy = $publish($source->code, PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing));

        $this->assertSame(1, $policy->version);
        $this->assertNull($policy->effectiveTo);
        $this->assertEquals($this->clock->now()->toDateTimeImmutable(), $policy->effectiveFrom);
        $this->assertSame(SourcePolicyStatus::Reviewing, $source->fresh()?->policy_status);
    }

    public function test_publishing_changed_terms_closes_the_open_version_and_opens_the_next(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);
        $first = $publish($source->code, PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing));

        $this->clock->travelTo('2026-12-20 08:00:00');
        $second = $publish($source->code, PolicyFixtures::terms(status: SourcePolicyStatus::Approved));

        $this->assertSame(2, $second->version);
        $this->assertNull($second->effectiveTo);

        $closedFirst = SourcePolicyRecord::query()->findOrFail($first->policyId);
        $this->assertEquals($second->effectiveFrom, $closedFirst->effective_to);
        $this->assertSame(1, SourcePolicyRecord::query()->where('source_id', $source->id)->whereNull('effective_to')->count());
        $this->assertSame(SourcePolicyStatus::Approved, $source->fresh()?->policy_status);
    }

    public function test_publishing_unchanged_terms_creates_no_new_version(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);

        $first = $publish($source->code, PolicyFixtures::terms());
        $this->clock->travelTo('2026-12-20 08:00:00');
        $again = $publish($source->code, PolicyFixtures::terms());

        $this->assertSame($first->policyId, $again->policyId);
        $this->assertSame(1, SourcePolicyRecord::query()->where('source_id', $source->id)->count());
    }

    public function test_the_polling_window_survives_a_database_round_trip_and_unchanged_terms_stay_a_no_op(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);
        $window = new PollingWindow('Europe/Warsaw', [1, 2, 3, 4, 5], '08:00', '18:00');

        $first = $publish($source->code, PolicyFixtures::terms(pollingWindow: $window));
        $stored = $this->app->make(GetEffectivePolicy::class)($source->code);

        $this->assertNotNull($stored);
        $this->assertEquals($window, $stored->terms->pollingWindow);
        $this->assertEquals(['timezone' => 'Europe/Warsaw', 'days' => [1, 2, 3, 4, 5], 'start' => '08:00', 'end' => '18:00'], SourcePolicyRecord::query()->findOrFail($first->policyId)->polling_window);

        $again = $publish($source->code, PolicyFixtures::terms(pollingWindow: new PollingWindow('Europe/Warsaw', [5, 4, 3, 2, 1], '08:00', '18:00')));

        $this->assertSame($first->policyId, $again->policyId);
        $this->assertSame(1, SourcePolicyRecord::query()->where('source_id', $source->id)->count());
    }

    public function test_changing_only_the_polling_window_publishes_a_new_immutable_version(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);

        $withoutWindow = $publish($source->code, PolicyFixtures::terms());
        $this->clock->travelTo('2026-12-12 08:00:00');
        $withWindow = $publish($source->code, PolicyFixtures::terms(pollingWindow: PollingWindow::workingHours()));
        $this->clock->travelTo('2026-12-13 08:00:00');
        $widened = $publish($source->code, PolicyFixtures::terms(pollingWindow: new PollingWindow('Europe/Warsaw', [1, 2, 3, 4, 5], '07:00', '19:00')));

        $this->assertSame([1, 2, 3], [$withoutWindow->version, $withWindow->version, $widened->version]);
        $this->assertNull(SourcePolicyRecord::query()->findOrFail($withoutWindow->policyId)->polling_window);
        $this->assertSame('08:00', SourcePolicyRecord::query()->findOrFail($withWindow->policyId)->polling_window['start'] ?? null);
        $this->assertSame('07:00', SourcePolicyRecord::query()->findOrFail($widened->policyId)->polling_window['start'] ?? null);
    }

    public function test_publishing_for_an_unknown_source_fails(): void
    {
        $publish = $this->app->make(PublishSourcePolicyVersion::class);

        $this->expectException(UnknownSource::class);

        $publish('does_not_exist', PolicyFixtures::terms());
    }

    public function test_a_new_version_cannot_start_before_the_version_it_replaces(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);
        $publish($source->code, PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing));

        $this->expectException(InvalidArgumentException::class);

        $publish($source->code, PolicyFixtures::terms(), new DateTimeImmutable('2026-01-01T00:00:00Z'));
    }

    public function test_a_failure_while_inserting_the_next_version_keeps_the_open_version_open(): void
    {
        $source = Source::factory()->create();
        $publish = $this->app->make(PublishSourcePolicyVersion::class);
        $first = $publish($source->code, PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing));

        $real = $this->app->make(SourcePolicyRepository::class);
        $failing = new class($real) implements SourcePolicyRepository
        {
            public function __construct(private readonly SourcePolicyRepository $inner) {}

            public function effectivePolicy(string $sourceCode): ?SourcePolicy
            {
                return $this->inner->effectivePolicy($sourceCode);
            }

            public function lockOpenPolicy(string $sourceCode): ?SourcePolicy
            {
                return $this->inner->lockOpenPolicy($sourceCode);
            }

            public function closeOpenVersion(SourcePolicy $open, DateTimeImmutable $closedAt): void
            {
                $this->inner->closeOpenVersion($open, $closedAt);
            }

            public function insertNextVersion(string $sourceCode, SourcePolicyTerms $terms, DateTimeImmutable $effectiveFrom): SourcePolicy
            {
                throw new RuntimeException('insert failed');
            }
        };

        $this->clock->travelTo('2026-12-20 08:00:00');

        try {
            (new PublishSourcePolicyVersion($failing, $this->clock))($source->code, PolicyFixtures::terms());
            $this->fail('The publication should have failed.');
        } catch (RuntimeException) {
            $stillOpen = SourcePolicyRecord::query()->findOrFail($first->policyId);

            $this->assertNull($stillOpen->effective_to);
            $this->assertSame(1, SourcePolicyRecord::query()->where('source_id', $source->id)->count());
        }
    }

    public function test_the_effective_policy_query_returns_the_open_version_with_the_source_switch(): void
    {
        $source = Source::factory()->enabled()->create();
        $this->app->make(PublishSourcePolicyVersion::class)($source->code, PolicyFixtures::terms());

        $policy = $this->app->make(GetEffectivePolicy::class)($source->code);

        $this->assertNotNull($policy);
        $this->assertTrue($policy->sourceEnabled);
        $this->assertSame(1, $policy->version);
        $this->assertTrue($policy->terms->equals(PolicyFixtures::terms()));
        $this->assertNull($this->app->make(GetEffectivePolicy::class)('missing'));
    }

    public function test_a_source_cannot_be_enabled_without_an_approving_policy(): void
    {
        $source = Source::factory()->create();
        $setEnabled = $this->app->make(SetSourceEnabled::class);

        try {
            $setEnabled($source->code, true);
            $this->fail('Enabling without a policy should fail.');
        } catch (SourceCannotBeEnabled) {
            $this->assertFalse($source->fresh()?->enabled);
        }

        $this->app->make(PublishSourcePolicyVersion::class)($source->code, PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing));

        $this->expectException(SourceCannotBeEnabled::class);

        $setEnabled($source->code, true);
    }

    public function test_a_source_cannot_be_enabled_when_the_review_has_expired(): void
    {
        $source = Source::factory()->create();
        $this->app->make(PublishSourcePolicyVersion::class)($source->code, PolicyFixtures::terms());
        $this->clock->travelTo('2027-06-01 00:00:00');

        $this->expectException(SourceCannotBeEnabled::class);

        $this->app->make(SetSourceEnabled::class)($source->code, true);
    }

    public function test_the_kill_switch_stops_requests_on_the_next_gate_check(): void
    {
        $source = Source::factory()->create();
        $this->app->make(PublishSourcePolicyVersion::class)($source->code, PolicyFixtures::terms());
        $setEnabled = $this->app->make(SetSourceEnabled::class);
        $getPolicy = $this->app->make(GetEffectivePolicy::class);
        $gate = new PolicyGate($this->clock, $this->app->make(RateLimiter::class));
        $url = 'https://fake-source.test/jobs/1';

        $setEnabled($source->code, true);
        $enabledPolicy = $getPolicy($source->code);
        $this->assertNotNull($enabledPolicy);
        $this->assertTrue($gate->evaluate($enabledPolicy, 'GET', $url)->isAllowed());

        $setEnabled($source->code, false);
        $disabledPolicy = $getPolicy($source->code);
        $this->assertNotNull($disabledPolicy);
        $this->assertSame(DenialReason::SourceDisabled, $gate->evaluate($disabledPolicy, 'GET', $url)->reason);
    }

    public function test_disabling_an_unknown_source_fails(): void
    {
        $this->expectException(UnknownSource::class);

        $this->app->make(SetSourceEnabled::class)('does_not_exist', false);
    }
}
