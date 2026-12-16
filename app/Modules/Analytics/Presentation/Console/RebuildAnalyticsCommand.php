<?php

namespace App\Modules\Analytics\Presentation\Console;

use App\Modules\Analytics\Application\RebuildDailyFacts;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class RebuildAnalyticsCommand extends Command
{
    protected $signature = 'analytics:rebuild
        {from? : First day, YYYY-MM-DD; the day of the first listing when left out}
        {to? : Last day, YYYY-MM-DD; today when left out}';

    protected $description = 'Recalculate daily analytics facts from source history';

    public function handle(RebuildDailyFacts $rebuild): int
    {
        try {
            $days = $rebuild(
                $this->argument('from') === null ? null : (string) $this->argument('from'),
                $this->argument('to') === null ? null : (string) $this->argument('to'),
                fn (string $day) => $this->line("Built {$day}."),
            );
        } catch (InvalidArgumentException $invalid) {
            $this->error($invalid->getMessage());

            return self::INVALID;
        }

        $this->info("Rebuilt {$days} day(s).");

        return self::SUCCESS;
    }
}
