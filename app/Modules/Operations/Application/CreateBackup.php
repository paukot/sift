<?php

namespace App\Modules\Operations\Application;

use App\Modules\Operations\Application\Contracts\DatabaseBackups;
use App\Modules\Operations\Application\Contracts\RetentionLog;
use App\Shared\Clock\Clock;

/**
 * One backup, then the expiry of old ones, so deleted content also ages out of
 * backups (docs/09, sections 6 and 7). A failed dump deletes nothing.
 */
final readonly class CreateBackup
{
    public function __construct(
        private DatabaseBackups $backups,
        private RetentionLog $log,
        private Clock $clock,
    ) {}

    /**
     * @return array{path: string, expired: int}
     */
    public function __invoke(string $directory, string $key, int $keepDays): array
    {
        $path = $this->backups->create($directory, $key);
        $cutoff = $this->clock->now()->subDays($keepDays)->getTimestamp();
        $expired = 0;

        foreach (glob(rtrim($directory, '/').'/sift-*.dump.enc') ?: [] as $file) {
            if ($file !== $path && filemtime($file) < $cutoff && unlink($file)) {
                $expired++;
            }
        }

        $this->log->record('backup', null, null, ['expired' => $expired, 'bytes' => (int) filesize($path)]);

        return ['path' => $path, 'expired' => $expired];
    }
}
