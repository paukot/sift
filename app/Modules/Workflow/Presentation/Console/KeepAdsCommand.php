<?php

namespace App\Modules\Workflow\Presentation\Console;

use App\Modules\Workflow\Application\KeepMissingAds;
use Illuminate\Console\Command;

/**
 * Copies the ads of applications that have no copy yet. Safe to repeat.
 */
final class KeepAdsCommand extends Command
{
    protected $signature = 'workflow:keep-ads';

    protected $description = 'Keep a copy of every ad that was applied to and has none yet, while its text is still stored';

    public function handle(KeepMissingAds $keep): int
    {
        $this->info("Kept {$keep()} ads.");

        return self::SUCCESS;
    }
}
