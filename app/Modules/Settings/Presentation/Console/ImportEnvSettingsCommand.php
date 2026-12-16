<?php

namespace App\Modules\Settings\Presentation\Console;

use App\Modules\Settings\Application\ImportEnvironmentSettings;
use Illuminate\Console\Command;

final class ImportEnvSettingsCommand extends Command
{
    protected $signature = 'settings:import-env';

    protected $description = 'Copy the settings set in .env into the app, so they can be managed on the Settings page';

    public function handle(ImportEnvironmentSettings $import): int
    {
        $imported = $import();

        if ($imported === []) {
            $this->components->info('Nothing to import. (With a cached configuration .env is not read: run config:clear first.)');

            return self::SUCCESS;
        }

        // Names only; several of these are secrets.
        $this->components->bulletList($imported);
        $this->components->info(count($imported).' setting(s) saved in the app. You can remove these lines from .env.');

        return self::SUCCESS;
    }
}
