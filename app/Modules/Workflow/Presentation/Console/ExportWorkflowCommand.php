<?php

namespace App\Modules\Workflow\Presentation\Console;

use App\Modules\Workflow\Application\ExportPersonalWorkflow;
use Illuminate\Console\Command;

/**
 * Prints one user's private workflow as JSON: states, status timeline, notes
 * and tags. This is the personal export; market exports never carry it.
 */
final class ExportWorkflowCommand extends Command
{
    protected $signature = 'workflow:export {user : The id of the user whose workflow to export}';

    protected $description = 'Export one user\'s private workflow (states, timeline, notes, tags, applications) as JSON';

    public function handle(ExportPersonalWorkflow $export): int
    {
        $this->line(json_encode($export((string) $this->argument('user')), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
