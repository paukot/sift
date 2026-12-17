<?php

namespace App\Modules\Matching\Presentation\Console;

use App\Modules\Matching\Application\RecalculateActivePresets;
use Illuminate\Console\Command;

/**
 * Queues the recalculation of every active preset version under the current
 * matcher, ranking and conversion versions. Run once after a deploy that
 * changes one of them; then `feed:rebuild` once the `match` queue drains.
 */
final class RecalculatePresetsCommand extends Command
{
    protected $signature = 'presets:recalculate';

    protected $description = 'Queue the recalculation of every active preset version under the current matcher and ranking';

    public function handle(RecalculateActivePresets $recalculate): int
    {
        $queued = $recalculate();

        $this->info("Queued {$queued} active preset version(s) for recalculation.");

        return self::SUCCESS;
    }
}
