<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Modules\Settings\Domain\SettingGroup;
use App\Modules\Settings\Domain\SettingsCatalog;
use App\Modules\Settings\Domain\SettingType;
use App\Modules\Sources\Application\PublishCatalogPolicy;
use App\Modules\Sources\Domain\SourceNotSeeded;
use Illuminate\Contracts\Config\Repository;
use Psr\Log\LoggerInterface;

/**
 * Saves one section of the settings page. Only what differs from the value in
 * force is stored, so a setting nobody touched keeps following the environment.
 *
 * Where a source's policy lists its search pages one by one, a changed list is
 * published as a new policy version, or the gate would refuse the new pages.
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
            } else {
                $this->store->put($setting->key, $values[$setting->field], $secret);
            }

            $changed[] = $setting->field;

            if ($setting->policySource !== null) {
                $policies[] = $setting->policySource;
            }
        }

        ($this->apply)();

        foreach ($policies as $sourceCode) {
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
