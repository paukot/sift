<?php

namespace App\Modules\Matching\Presentation\Console;

use App\Modules\Matching\Application\AgeFeed;
use Illuminate\Console\Command;

final class AgeFeedCommand extends Command
{
    protected $signature = 'feed:age';

    protected $description = 'Rescore listings that crossed an age limit and recheck expired vacancies, without alerts';

    public function handle(AgeFeed $age): int
    {
        $result = $age();

        $this->info("Queued {$result['rescored']} listing(s) for rescoring; rechecked {$result['refreshed']} expired vacancy(ies).");

        return self::SUCCESS;
    }
}
