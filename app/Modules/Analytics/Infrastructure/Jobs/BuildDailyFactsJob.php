<?php

namespace App\Modules\Analytics\Infrastructure\Jobs;

use App\Modules\Analytics\Application\BuildDailyFacts;
use App\Shared\Queue\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Builds one day of facts on the `analytics` queue. The payload is the date
 * alone. A day is replaced as a whole, so running it twice is harmless.
 */
#[Timeout(75)]
#[Tries(3)]
final class BuildDailyFactsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $uniqueFor = 900;

    public function __construct(public readonly string $date)
    {
        $this->onQueue(QueueName::Analytics->value);
    }

    public function uniqueId(): string
    {
        return $this->date;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(BuildDailyFacts $build): void
    {
        $build->day($this->date);
    }
}
