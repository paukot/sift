<?php

namespace Tests\Unit\Ingestion;

use App\Modules\Ingestion\Domain\PollSchedule;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class PollScheduleTest extends TestCase
{
    private function now(string $time = '2026-12-11T12:00:00Z'): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    public function test_a_source_that_never_ran_is_due_immediately(): void
    {
        $schedule = new PollSchedule(15, 60);

        $this->assertTrue($schedule->isDue('fake_source', null, $this->now()));
    }

    public function test_the_jitter_is_stable_and_never_random(): void
    {
        $schedule = new PollSchedule(15, 60);

        $this->assertSame($schedule->jitterSecondsFor('no_fluff_jobs'), $schedule->jitterSecondsFor('no_fluff_jobs'));
        $this->assertSame($schedule->jitterSecondsFor('fake_source'), (new PollSchedule(15, 60))->jitterSecondsFor('fake_source'));
        $this->assertSame(crc32('fake_source') % 61, $schedule->jitterSecondsFor('fake_source'));
    }

    public function test_different_sources_get_different_offsets(): void
    {
        $schedule = new PollSchedule(15, 60);
        $offsets = array_map(
            $schedule->jitterSecondsFor(...),
            ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'],
        );

        $this->assertGreaterThan(1, count(array_unique($offsets)), 'All sources would start together.');
        $this->assertLessThanOrEqual(60, max($offsets));
    }

    public function test_jitter_is_capped_at_half_the_interval(): void
    {
        $schedule = new PollSchedule(1, 600);

        for ($i = 0; $i < 50; $i++) {
            $this->assertLessThanOrEqual(30, $schedule->jitterSecondsFor('source_'.$i));
        }
    }

    public function test_the_next_due_time_is_last_run_plus_interval_plus_jitter(): void
    {
        $schedule = new PollSchedule(15, 60);
        $last = $this->now('2026-12-11T12:00:00Z');
        $expectedSeconds = 15 * 60 + $schedule->jitterSecondsFor('no_fluff_jobs');

        $due = $schedule->nextDueAt('no_fluff_jobs', $last, $this->now());

        $this->assertSame($expectedSeconds, $due->getTimestamp() - $last->getTimestamp());
        $this->assertFalse($schedule->isDue('no_fluff_jobs', $last, $last->modify('+'.($expectedSeconds - 1).' seconds')));
        $this->assertTrue($schedule->isDue('no_fluff_jobs', $last, $last->modify('+'.$expectedSeconds.' seconds')));
    }

    public function test_a_per_source_interval_overrides_the_default(): void
    {
        $schedule = new PollSchedule(15, 0, ['fake_source' => 1]);

        $this->assertSame(60, $schedule->intervalSecondsFor('fake_source'));
        $this->assertSame(900, $schedule->intervalSecondsFor('other'));
        $this->assertSame(0, $schedule->jitterSecondsFor('fake_source'));
    }
}
