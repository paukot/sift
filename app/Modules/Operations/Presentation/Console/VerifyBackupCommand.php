<?php

namespace App\Modules\Operations\Presentation\Console;

use App\Modules\Operations\Application\VerifyBackup;
use Illuminate\Console\Command;
use RuntimeException;

final class VerifyBackupCommand extends Command
{
    protected $signature = 'backup:verify
        {file? : The backup to restore; the newest one by default}
        {--keep : Leave the restored database in place, for a real recovery}';

    protected $description = 'Restore a backup into a throwaway database and check it';

    public function handle(VerifyBackup $verify): int
    {
        $file = $this->argument('file');

        try {
            $result = $verify(
                is_string($file) ? $file : null,
                config()->string('sift.backup.path'),
                config()->string('sift.backup.key', ''),
                (bool) $this->option('keep'),
            );
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['counts'] as $table => $rows) {
            $this->components->twoColumnDetail($table, $rows.' rows');
        }

        $this->components->info("Restored {$result['path']} in {$result['seconds']} s.");

        if ($this->option('keep')) {
            $this->components->info("Kept as database {$result['database']}. Set DB_DATABASE to it to use it.");
        }

        return self::SUCCESS;
    }
}
