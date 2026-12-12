<?php

namespace App\Modules\Ingestion\Presentation\Console;

use App\Modules\Ingestion\Application\FinalizeStuckRuns;
use Illuminate\Console\Command;

/**
 * Safety job: finalises runs whose fetch tasks are all final or that have been
 * idle for too long. Scheduled every ten minutes.
 */
final class FinalizeStuckRunsCommand extends Command
{
    protected $signature = 'ingestion:finalize-stuck-runs';

    protected $description = 'Finalise ingestion runs that wait for detail fetches that will never finish';

    public function handle(FinalizeStuckRuns $finalize): int
    {
        $count = $finalize();

        $this->components->info($count === 0 ? 'No run needed finalising.' : 'Finalised '.$count.' run(s).');

        return self::SUCCESS;
    }
}
