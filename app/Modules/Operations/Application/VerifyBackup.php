<?php

namespace App\Modules\Operations\Application;

use App\Modules\Operations\Application\Contracts\DatabaseBackups;
use App\Modules\Operations\Application\Contracts\RetentionLog;
use RuntimeException;

/**
 * A restore rehearsal. Its outcome and duration are recorded (docs/09, section 7).
 */
final readonly class VerifyBackup
{
    public function __construct(
        private DatabaseBackups $backups,
        private RetentionLog $log,
    ) {}

    /**
     * @return array{path: string, seconds: int, database: string, counts: array<string, int>}
     */
    public function __invoke(?string $path, string $directory, string $key, bool $keep = false): array
    {
        if ($path === null) {
            $files = glob(rtrim($directory, '/').'/sift-*.dump.enc') ?: [];
            // The timestamp in the name sorts chronologically.
            sort($files);
            $path = array_pop($files) ?? throw new RuntimeException("There is no backup in {$directory}.");
        }

        $started = microtime(true);
        ['database' => $database, 'counts' => $counts] = $this->backups->verify($path, $key, $keep);
        $seconds = (int) ceil(microtime(true) - $started);

        $this->log->record('restore', null, null, ['seconds' => $seconds, ...$counts]);

        return ['path' => $path, 'seconds' => $seconds, 'database' => $database, 'counts' => $counts];
    }
}
