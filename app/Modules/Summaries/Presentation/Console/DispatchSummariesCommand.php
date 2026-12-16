<?php

namespace App\Modules\Summaries\Presentation\Console;

use App\Modules\Summaries\Application\DispatchSummaryWork;
use Illuminate\Console\Command;

final class DispatchSummariesCommand extends Command
{
    protected $signature = 'summaries:dispatch';

    protected $description = 'Delete summaries no longer permitted, queue new ones for feed vacancies and retry due ones';

    public function handle(DispatchSummaryWork $dispatch): int
    {
        $result = $dispatch();

        $this->info("Purged {$result['purged']}, dispatched {$result['dispatched']}.");

        return self::SUCCESS;
    }
}
