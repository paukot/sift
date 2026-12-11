<?php

namespace App\Modules\Taxonomy\Presentation\Console;

use App\Modules\Taxonomy\Application\SyncTaxonomyDictionary;
use Illuminate\Console\Command;
use LogicException;

/**
 * Materialises the in-code taxonomy dictionary into the taxonomy tables. Run
 * it after deploying a dictionary change; running it twice changes nothing the
 * second time.
 */
final class SyncTaxonomyCommand extends Command
{
    protected $signature = 'taxonomy:sync';

    protected $description = 'Materialise the in-code taxonomy dictionary as the active version when it differs';

    public function handle(SyncTaxonomyDictionary $sync): int
    {
        try {
            $result = $sync();
        } catch (LogicException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $summary = sprintf(
            '%s dictionary %s: %d terms, %d aliases (version %d)',
            $result->bundle,
            $result->dictionaryVersion,
            $result->termCount,
            $result->aliasCount,
            $result->version,
        );

        if ($result->changed) {
            $this->components->info('Activated '.$summary.'.');
        } else {
            $this->components->info('Unchanged: '.$summary.'.');
        }

        return self::SUCCESS;
    }
}
