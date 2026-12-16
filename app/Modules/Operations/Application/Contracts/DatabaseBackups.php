<?php

namespace App\Modules\Operations\Application\Contracts;

use RuntimeException;

/**
 * Writes encrypted copies of the database and proves that one can be restored.
 */
interface DatabaseBackups
{
    /**
     * Writes a new encrypted backup into the directory and returns its path.
     *
     * @throws RuntimeException when the dump or the encryption fails; no partial file is left.
     */
    public function create(string $directory, string $key): string;

    /**
     * Restores the backup into a new database, compares it with what a healthy
     * one must hold and drops that database again, unless asked to keep it for
     * a real recovery. No existing database is ever written to.
     *
     * @return array{database: string, counts: array<string, int>} the row count of each checked table in the restored copy
     *
     * @throws RuntimeException when the file cannot be decrypted or restored, or a checked table is missing.
     */
    public function verify(string $path, string $key, bool $keep = false): array;
}
