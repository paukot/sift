<?php

namespace App\Modules\Operations\Presentation\Console;

use App\Modules\Operations\Application\CreateBackup;
use Illuminate\Console\Command;
use RuntimeException;

final class CreateBackupCommand extends Command
{
    protected $signature = 'backup:create';

    protected $description = 'Write an encrypted database backup and delete the ones past retention';

    public function handle(CreateBackup $create): int
    {
        $key = config()->string('sift.backup.key', '');

        if ($key === '') {
            $this->components->error('Set SIFT_BACKUP_KEY first: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"');

            return self::FAILURE;
        }

        try {
            $result = $create(config()->string('sift.backup.path'), $key, config()->integer('sift.retention.backup_days'));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Wrote {$result['path']} and deleted {$result['expired']} expired backup(s).");

        return self::SUCCESS;
    }
}
