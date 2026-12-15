<?php

namespace App\Modules\Matching\Presentation\Console;

use App\Modules\Matching\Application\ProjectFeed;
use Illuminate\Console\Command;

/**
 * Rebuilds the personal feed read model from evaluations, clusters and
 * listings. Safe to run at any time: a row is a pure function of those, and the
 * workflow status of an existing row is kept.
 */
final class RebuildFeedCommand extends Command
{
    protected $signature = 'feed:rebuild';

    protected $description = 'Rebuild the personal feed projection from evaluations and clusters';

    public function handle(ProjectFeed $project): int
    {
        $written = $project->rebuildAll();

        $this->info("Rebuilt the feed: {$written} row(s) written.");

        return self::SUCCESS;
    }
}
