<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Modules\Settings\Domain\SettingsCatalog;
use Illuminate\Contracts\Config\Repository;

/**
 * Lays the saved settings over the configuration, so every reader of a config
 * key sees them without knowing where they came from. It runs before each web
 * request, console command and queued job; a long-running worker therefore
 * picks up a change on its next job, without a restart.
 *
 * It must be one instance per process: it remembers what it replaced, and puts
 * that back first, so a setting the owner reset falls back to the environment.
 */
final class ApplyStoredSettings
{
    /** @var array<string, mixed> */
    private array $replaced = [];

    public function __construct(
        private readonly SettingsStore $store,
        private readonly Repository $config,
    ) {}

    public function __invoke(): void
    {
        foreach ($this->replaced as $key => $value) {
            $this->config->set($key, $value);
        }

        $this->replaced = [];
        $stored = $this->store->all();

        foreach (SettingsCatalog::all() as $setting) {
            if (! array_key_exists($setting->key, $stored)) {
                continue;
            }

            $this->replaced[$setting->key] = $this->config->get($setting->key);
            $this->config->set($setting->key, $stored[$setting->key]);
        }
    }
}
