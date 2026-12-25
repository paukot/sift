<?php

namespace Tests\Unit\Operations;

use App\Modules\Operations\Domain\LastRunOutcome;
use App\Modules\Operations\Domain\SourceHealthEvaluator;
use App\Modules\Operations\Domain\SourceHealthFacts;
use App\Modules\Operations\Domain\SourceHealthState;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;

class SourceHealthEvaluatorTest extends TestCase
{
    private const NOW = '2026-12-11 12:00:00';

    private const INTERVAL_SECONDS = 900;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function facts(array $overrides = []): SourceHealthFacts
    {
        return new SourceHealthFacts(...[
            'enabled' => true,
            'policyBlocksPolling' => false,
            'lastFinishedOutcome' => LastRunOutcome::Succeeded,
            'lastSucceededAt' => new DateTimeImmutable('2026-12-11 11:55:00'),
            'incidentOpen' => false,
            'pollIntervalSeconds' => self::INTERVAL_SECONDS,
            ...$overrides,
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, SourceHealthState}>
     */
    public static function judgements(): iterable
    {
        yield 'a source with the kill switch off is disabled even when its policy blocks it' => [
            ['enabled' => false, 'policyBlocksPolling' => true, 'lastFinishedOutcome' => LastRunOutcome::Blocked],
            SourceHealthState::Disabled,
        ];
        yield 'an enabled source whose policy refuses it is blocked even before any run' => [
            ['policyBlocksPolling' => true, 'lastFinishedOutcome' => null, 'lastSucceededAt' => null],
            SourceHealthState::Blocked,
        ];
        yield 'an enabled source with no finished run has never run' => [
            ['lastFinishedOutcome' => null, 'lastSucceededAt' => null],
            SourceHealthState::NeverRun,
        ];
        yield 'a blocked last run only degrades, because the next run starts by itself' => [
            ['lastFinishedOutcome' => LastRunOutcome::Blocked],
            SourceHealthState::Degraded,
        ];
        yield 'a failed last run is degraded' => [
            ['lastFinishedOutcome' => LastRunOutcome::Failed],
            SourceHealthState::Degraded,
        ];
        yield 'a partial last run is degraded' => [
            ['lastFinishedOutcome' => LastRunOutcome::Partial],
            SourceHealthState::Degraded,
        ];
        yield 'an open incident is degraded' => [
            ['incidentOpen' => true],
            SourceHealthState::Degraded,
        ];
        yield 'finished runs without any success are degraded' => [
            ['lastFinishedOutcome' => LastRunOutcome::Cancelled, 'lastSucceededAt' => null],
            SourceHealthState::Degraded,
        ];
        yield 'a success older than twice the interval is degraded' => [
            ['lastSucceededAt' => new DateTimeImmutable('2026-12-11 11:29:59')],
            SourceHealthState::Degraded,
        ];
        yield 'a success exactly twice the interval ago is still healthy' => [
            ['lastSucceededAt' => new DateTimeImmutable('2026-12-11 11:30:00')],
            SourceHealthState::Healthy,
        ];
        yield 'a recent success is healthy' => [
            [],
            SourceHealthState::Healthy,
        ];
        yield 'a cancelled last run after a recent success stays healthy' => [
            ['lastFinishedOutcome' => LastRunOutcome::Cancelled],
            SourceHealthState::Healthy,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('judgements')]
    public function test_the_first_applicable_rule_decides_the_state(array $overrides, SourceHealthState $expected): void
    {
        $evaluator = new SourceHealthEvaluator(new FrozenClock(self::NOW));

        $this->assertSame($expected, $evaluator->assess($this->facts($overrides))->state);
    }

    public function test_the_staleness_threshold_follows_the_poll_interval(): void
    {
        $evaluator = new SourceHealthEvaluator(new FrozenClock(self::NOW));
        $fiveMinutesAgo = new DateTimeImmutable('2026-12-11 11:55:00');

        $this->assertSame(
            SourceHealthState::Degraded,
            $evaluator->assess($this->facts(['lastSucceededAt' => $fiveMinutesAgo, 'pollIntervalSeconds' => 60]))->state,
        );
        $this->assertSame(
            SourceHealthState::Healthy,
            $evaluator->assess($this->facts(['lastSucceededAt' => $fiveMinutesAgo, 'pollIntervalSeconds' => 180]))->state,
        );
    }

    public function test_staleness_uses_the_open_time_of_the_polling_window_when_it_is_given(): void
    {
        $evaluator = new SourceHealthEvaluator(new FrozenClock(self::NOW));
        $lastFriday = new DateTimeImmutable('2026-12-04 16:55:00');

        $this->assertSame(
            SourceHealthState::Degraded,
            $evaluator->assess($this->facts(['lastSucceededAt' => $lastFriday]))->state,
            'Without a window the wall-clock age decides.',
        );
        $this->assertSame(
            SourceHealthState::Healthy,
            $evaluator->assess($this->facts(['lastSucceededAt' => $lastFriday, 'openSecondsSinceLastSuccess' => 2 * self::INTERVAL_SECONDS]))->state,
        );
        $this->assertSame(
            SourceHealthState::Degraded,
            $evaluator->assess($this->facts(['lastSucceededAt' => $lastFriday, 'openSecondsSinceLastSuccess' => 2 * self::INTERVAL_SECONDS + 1]))->state,
        );
    }

    public function test_every_assessment_explains_itself(): void
    {
        $evaluator = new SourceHealthEvaluator(new FrozenClock(self::NOW));

        foreach (self::judgements() as [$overrides]) {
            $this->assertNotSame('', $evaluator->assess($this->facts($overrides))->reason);
        }
    }
}
