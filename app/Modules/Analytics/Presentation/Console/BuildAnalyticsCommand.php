<?php

namespace App\Modules\Analytics\Presentation\Console;

use App\Modules\Analytics\Application\QueueDueDays;
use Illuminate\Console\Command;

final class BuildAnalyticsCommand extends Command
{
    protected $signature = 'analytics:build';

    protected $description = 'Queue the daily facts of today, yesterday and any day not built yet';

    public function handle(QueueDueDays $queue): int
    {
        $this->info('Queued '.$queue().' day(s).');

        return self::SUCCESS;
    }
}
