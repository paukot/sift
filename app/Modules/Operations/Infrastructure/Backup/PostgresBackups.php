<?php

namespace App\Modules\Operations\Infrastructure\Backup;

use App\Modules\Operations\Application\Contracts\DatabaseBackups;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Backups through the PostgreSQL client tools. The plain dump exists only as a
 * private temporary file and is removed whatever happens.
 */
final readonly class PostgresBackups implements DatabaseBackups
{
    /** Tables whose loss would lose durable state (docs/12, section 10). */
    private const CHECKED_TABLES = [
        'migrations', 'users', 'sources', 'source_policies', 'source_cursors', 'source_listings', 'listing_snapshots',
        'job_clusters', 'role_presets', 'user_job_states', 'notification_outbox',
    ];

    /**
     * @param  array{host?: string, port?: int|string, database: string, username?: string, password?: string}  $connection
     */
    public function __construct(
        private array $connection,
        private SecretStreamCipher $cipher,
        private Clock $clock,
    ) {}

    public function create(string $directory, string $key): string
    {
        if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
            throw new RuntimeException("Cannot create {$directory}.");
        }

        $path = rtrim($directory, '/').'/sift-'.$this->clock->now()->utc()->format('Ymd-His').'-'.Str::lower(Str::random(4)).'.dump.enc';
        $plain = $this->temporaryFile();

        try {
            $this->run(['pg_dump', '--format=custom', '--no-owner', '--file='.$plain, $this->connection['database']]);
            $this->cipher->encrypt($plain, $path, $key);
            chmod($path, 0600);
        } catch (Throwable $failure) {
            if (is_file($path)) {
                unlink($path);
            }

            throw $failure;
        } finally {
            unlink($plain);
        }

        return $path;
    }

    public function verify(string $path, string $key, bool $keep = false): array
    {
        $plain = $this->temporaryFile();
        $script = $this->temporaryFile();
        // Always a new name, so dropping it can never touch an existing database.
        $scratch = 'sift_restore_check_'.Str::lower(Str::random(10));

        try {
            $this->cipher->decrypt($path, $plain, $key);
            $this->run(['createdb', $scratch]);

            $restored = false;

            try {
                $this->run(['pg_restore', '--no-owner', '--file='.$script, $plain]);
                $this->dropUnknownSettings($script);
                $this->run(['psql', '--no-psqlrc', '--quiet', '--set=ON_ERROR_STOP=1', '--dbname='.$scratch, '--file='.$script]);
                $counts = [];

                foreach (self::CHECKED_TABLES as $table) {
                    $counts[$table] = (int) $this->run(['psql', '--no-psqlrc', '--tuples-only', '--no-align', '--dbname='.$scratch, '--command=SELECT count(*) FROM '.$table]);
                }

                if ($counts['migrations'] === 0) {
                    throw new RuntimeException('The restored database records no migrations.');
                }

                $restored = true;

                return ['database' => $scratch, 'counts' => $counts];
            } finally {
                if (! $keep || ! $restored) {
                    $this->run(['dropdb', '--if-exists', $scratch]);
                }
            }
        } finally {
            unlink($plain);
            unlink($script);
        }
    }

    /**
     * A newer pg_dump opens its script with settings an older server rejects
     * (transaction_timeout arrived in PostgreSQL 17). Only the preamble is
     * touched, never data.
     */
    private function dropUnknownSettings(string $script): void
    {
        $contents = fopen($script, 'r+b');

        if ($contents === false) {
            throw new RuntimeException('Cannot read the restore script.');
        }

        for ($line = 0; $line < 40; $line++) {
            $position = (int) ftell($contents);
            $text = fgets($contents);

            if ($text === false) {
                break;
            }

            if (rtrim($text) === 'SET transaction_timeout = 0;') {
                // Overwritten in place with a comment of the same length.
                fseek($contents, $position);
                fwrite($contents, '--'.str_repeat(' ', strlen(rtrim($text, "\n")) - 2));
                break;
            }
        }

        fclose($contents);
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sift-backup-');

        if ($path === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        return $path;
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): string
    {
        $result = Process::timeout(1800)->env(array_filter([
            'PGHOST' => (string) ($this->connection['host'] ?? ''),
            'PGPORT' => (string) ($this->connection['port'] ?? ''),
            'PGUSER' => (string) ($this->connection['username'] ?? ''),
            'PGPASSWORD' => (string) ($this->connection['password'] ?? ''),
        ]))->run($command);

        if ($result->failed()) {
            throw new RuntimeException($command[0].' failed: '.Str::limit(trim($result->errorOutput()), 300));
        }

        return trim($result->output());
    }
}
