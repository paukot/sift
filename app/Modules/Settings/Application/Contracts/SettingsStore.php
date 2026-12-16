<?php

namespace App\Modules\Settings\Application\Contracts;

/**
 * The values the admin saved in the app, keyed by configuration key.
 */
interface SettingsStore
{
    /**
     * @return array<string, mixed>
     */
    public function all(): array;

    public function put(string $key, mixed $value, bool $secret): void;

    public function forget(string $key): void;
}
