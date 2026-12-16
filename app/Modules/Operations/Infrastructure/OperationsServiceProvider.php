<?php

namespace App\Modules\Operations\Infrastructure;

use App\Modules\Operations\Application\Contracts\DatabaseBackups;
use App\Modules\Operations\Application\Contracts\RetentionLog;
use App\Modules\Operations\Infrastructure\Backup\PostgresBackups;
use App\Modules\Operations\Infrastructure\Backup\SecretStreamCipher;
use App\Modules\Operations\Infrastructure\Persistence\DatabaseRetentionLog;
use App\Shared\Clock\Clock;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Operations application contracts to their infrastructure.
 */
final class OperationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RetentionLog::class, DatabaseRetentionLog::class);

        $this->app->bind(DatabaseBackups::class, function (): PostgresBackups {
            /** @var array{host?: string, port?: int|string, database: string, username?: string, password?: string} $connection */
            $connection = config()->array('database.connections.pgsql');

            return new PostgresBackups($connection, new SecretStreamCipher, $this->app->make(Clock::class));
        });
    }
}
