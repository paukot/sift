<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Modules\Settings\Domain\SettingDefinition;
use App\Modules\Settings\Domain\SettingGroup;
use App\Modules\Settings\Domain\SettingsCatalog;
use App\Modules\Settings\Domain\SettingType;
use App\Modules\Sources\Application\PublishCatalogPolicy;
use App\Modules\Sources\Domain\SourceNotSeeded;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Env;
use Psr\Log\LoggerInterface;

/**
 * Saves one section of the settings page. Only what differs from the value in
 * force is stored, so a setting nobody touched keeps following the environment.
 *
 * A setting a source policy is built from (its rate, its collection window,
 * how long fetched pages are kept) is published as a new policy version, so
 * the gate enforces it from the next request and the change is on record.
 */
final readonly class UpdateSettings
{
    public function __construct(
        private SettingsStore $store,
        private ApplyStoredSettings $apply,
        private Repository $config,
        private PublishCatalogPolicy $publishPolicy,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Configuration values keyed by field; an empty secret means "keep".
     * @param  list<string>  $reset  Fields that go back to the environment or default.
     * @return list<string> The fields that changed.
     */
    public function __invoke(string $group, array $values, array $reset): array
    {
        $resolved = SettingGroup::from($group);
        ($this->apply)();
        $stored = $this->store->all();
        $changed = [];
        $policies = [];

        foreach (SettingsCatalog::inGroup($resolved) as $setting) {
            $secret = $setting->type === SettingType::Secret;

            if (in_array($setting->field, $reset, true)) {
                $this->store->forget($setting->key);
            } elseif (! array_key_exists($setting->field, $values)) {
                continue;
            } elseif ($secret ? blank($values[$setting->field]) : $values[$setting->field] === $this->config->get($setting->key)) {
                continue;
            } elseif (! $secret && $setting->nullable && blank($values[$setting->field]) && blank(Env::get($setting->env)) && array_key_exists($setting->key, $stored)) {
                $this->store->forget($setting->key);
            } else {
                $this->store->put($setting->key, $values[$setting->field], $secret);
            }

            $changed[] = $setting->field;

            if ($setting->policySource === SettingDefinition::ALL_SOURCES) {
                array_push($policies, ...$this->publishPolicy->sourceCodes());
            } elseif ($setting->policySource !== null) {
                $policies[] = $setting->policySource;
            }
        }

        ($this->apply)();

        foreach (array_unique($policies) as $sourceCode) {
            try {
                $this->publishPolicy->forSource($sourceCode);
            } catch (SourceNotSeeded) {
                // Seeding publishes the policy from the same settings.
            }
        }

        if ($changed !== []) {
            // Field names only: a value may be a secret.
            $this->logger->info('settings.updated', ['group' => $group, 'fields' => implode(',', $changed)]);
        }

        return $changed;
    }
}
