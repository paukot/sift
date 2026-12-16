<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Application\Contracts\SettingsStore;
use App\Modules\Settings\Application\Data\SettingsGroupView;
use App\Modules\Settings\Application\Data\SettingState;
use App\Modules\Settings\Domain\SettingDefinition;
use App\Modules\Settings\Domain\SettingGroup;
use App\Modules\Settings\Domain\SettingsCatalog;
use App\Modules\Settings\Domain\SettingType;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Env;

/**
 * Each setting with the value in force and where it comes from. A secret's
 * value never leaves this class; only whether one is set.
 */
final readonly class GetSettingsOverview
{
    public function __construct(
        private SettingsStore $store,
        private ApplyStoredSettings $apply,
        private Repository $config,
    ) {}

    /**
     * @return list<SettingsGroupView>
     */
    public function __invoke(): array
    {
        ($this->apply)();
        $stored = $this->store->all();

        return array_map(fn (SettingGroup $group): SettingsGroupView => new SettingsGroupView(
            key: $group->value,
            title: $group->title(),
            description: $group->description(),
            settings: array_map(
                fn (SettingDefinition $setting): SettingState => $this->state($setting, array_key_exists($setting->key, $stored)),
                SettingsCatalog::inGroup($group),
            ),
        ), SettingGroup::cases());
    }

    private function state(SettingDefinition $setting, bool $saved): SettingState
    {
        $value = $this->config->get($setting->key);

        return new SettingState(
            field: $setting->field,
            label: $setting->label,
            type: $setting->type->value,
            section: $setting->section,
            help: $setting->help,
            value: match ($setting->type) {
                SettingType::Secret => null,
                SettingType::Terms => implode(', ', is_array($value) ? array_filter($value, is_string(...)) : []),
                SettingType::Dollars => is_numeric($value) ? $value / 1_000_000 : 0,
                SettingType::Toggle => (bool) $value,
                SettingType::Weekdays => is_array($value) ? array_values(array_map(intval(...), $value)) : [],
                default => is_scalar($value) ? $value : '',
            },
            isSet: filled($value),
            origin: match (true) {
                $saved => 'saved',
                filled(Env::get($setting->env)) => 'env',
                default => 'default',
            },
            visibleWhen: $setting->visibleWhen,
        );
    }
}
