<?php

namespace App\Modules\Settings\Infrastructure\Persistence;

use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;

/**
 * The encrypter is resolved only when a secret is read or written: it needs the
 * APP_KEY, which does not exist yet while `composer install` runs `package:discover`
 * (a console command, so the stored settings are applied) on a fresh checkout.
 */
final readonly class DatabaseSettingsStore implements SettingsStore
{
    public function __construct(
        private Container $container,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function all(): array
    {
        try {
            $rows = DB::table('app_settings')->get(['key', 'value', 'is_secret']);
        } catch (QueryException) {
            // No database or no table yet (a fresh install, `package:discover`): the environment applies.
            return [];
        }

        $settings = [];

        foreach ($rows as $row) {
            try {
                $json = $row->is_secret ? (string) $this->encrypter()->decrypt($row->value, false) : $row->value;
            } catch (DecryptException) {
                $this->logger->error('settings.unreadable', ['setting' => $row->key, 'reason' => 'Encrypted with another APP_KEY.']);

                continue;
            }

            $settings[(string) $row->key] = json_decode($json, true);
        }

        return $settings;
    }

    public function put(string $key, mixed $value, bool $secret): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);

        DB::table('app_settings')->upsert(
            [[
                'key' => $key,
                'value' => $secret ? $this->encrypter()->encrypt($json, false) : $json,
                'is_secret' => $secret,
                'updated_at' => $this->clock->now(),
            ]],
            ['key'],
            ['value', 'is_secret', 'updated_at'],
        );
    }

    public function forget(string $key): void
    {
        DB::table('app_settings')->where('key', $key)->delete();
    }

    private function encrypter(): Encrypter
    {
        return $this->container->make(Encrypter::class);
    }
}
