<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Domain\SettingDefinition;
use App\Modules\Settings\Domain\SettingGroup;
use App\Modules\Settings\Domain\SettingsCatalog;
use App\Modules\Settings\Domain\SettingType;

/**
 * The shape of one section's form: what is accepted and how typed input
 * becomes the value configuration holds.
 */
final class SettingsForm
{
    private const MICRO = 1_000_000;

    /**
     * Split typed lists into their terms before they are validated.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, list<string>>
     */
    public function prepare(string $group, array $input): array
    {
        $prepared = [];

        foreach ($this->settings($group) as $setting) {
            $value = $input[$setting->field] ?? null;

            if ($setting->type !== SettingType::Terms || ! is_string($value)) {
                continue;
            }

            $terms = array_map(
                static fn (string $term): string => $setting->lowercase ? mb_strtolower(trim($term)) : trim($term),
                explode(',', $value),
            );
            $prepared[$setting->field] = array_values(array_unique(array_filter($terms, static fn (string $term): bool => $term !== '')));
        }

        return $prepared;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(string $group): array
    {
        $rules = [];
        $fields = [];

        foreach ($this->settings($group) as $setting) {
            $fields[] = $setting->field;
            $rules[$setting->field] = match ($setting->type) {
                SettingType::Terms => ['sometimes', 'required', 'array', 'min:'.$setting->min, 'max:'.$setting->max],
                SettingType::Integer => ['sometimes', 'required', 'integer', 'min:'.$setting->min, 'max:'.$setting->max],
                SettingType::Text => ['sometimes', 'required', 'string', 'regex:'.$setting->pattern],
                SettingType::Secret => ['sometimes', 'nullable', 'string', 'regex:'.$setting->pattern],
                SettingType::Toggle => ['sometimes', 'required', 'boolean'],
                SettingType::Dollars => ['sometimes', 'required', 'numeric', 'min:0', 'max:1000'],
            };

            if ($setting->type === SettingType::Terms) {
                $rules[$setting->field.'.*'] = ['string', 'regex:'.$setting->pattern];
            }
        }

        $rules['reset'] = ['sometimes', 'array'];
        $rules['reset.*'] = ['string', 'in:'.implode(',', $fields)];

        return $rules;
    }

    /**
     * @return array<string, string> field (and `field.*`) => the label used in error messages
     */
    public function attributes(string $group): array
    {
        $attributes = [];

        foreach ($this->settings($group) as $setting) {
            $label = ($setting->section === null ? '' : $setting->section.' ').mb_strtolower($setting->label);
            $attributes[$setting->field] = $label;
            $attributes[$setting->field.'.*'] = 'term in '.$label;
        }

        return $attributes;
    }

    /**
     * Validated input as configuration values, keyed by field.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function values(string $group, array $validated): array
    {
        $values = [];

        foreach ($this->settings($group) as $setting) {
            if (! array_key_exists($setting->field, $validated)) {
                continue;
            }

            $value = $validated[$setting->field];
            $values[$setting->field] = match ($setting->type) {
                SettingType::Integer => (int) $value,
                SettingType::Toggle => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                SettingType::Dollars => (int) round((float) $value * self::MICRO),
                default => $value,
            };
        }

        return $values;
    }

    /**
     * @return list<SettingDefinition>
     */
    private function settings(string $group): array
    {
        $resolved = SettingGroup::tryFrom($group);

        return $resolved === null ? [] : SettingsCatalog::inGroup($resolved);
    }
}
