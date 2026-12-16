<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Modules\Settings\Domain\SettingsCatalog;
use App\Modules\Settings\Domain\SettingType;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Env;

/**
 * Copies what the environment sets into the app's settings, once, so the
 * variables can then be removed from `.env`. A setting already saved in the app
 * is left alone.
 */
final readonly class ImportEnvironmentSettings
{
    public function __construct(
        private SettingsStore $store,
        private ApplyStoredSettings $apply,
        private Repository $config,
    ) {}

    /**
     * @return list<string> The environment variables that were copied.
     */
    public function __invoke(): array
    {
        ($this->apply)();
        $stored = $this->store->all();
        $imported = [];

        foreach (SettingsCatalog::all() as $setting) {
            if (array_key_exists($setting->key, $stored) || blank(Env::get($setting->env))) {
                continue;
            }

            $this->store->put($setting->key, $this->config->get($setting->key), $setting->type === SettingType::Secret);
            $imported[] = $setting->env;
        }

        ($this->apply)();

        return $imported;
    }
}
