<?php

namespace App\Modules\Settings\Application;

use App\Modules\Settings\Domain\SettingDefinition;
use App\Modules\Settings\Domain\SettingGroup;
use App\Modules\Settings\Domain\SettingsCatalog;
use App\Modules\Settings\Domain\SettingType;
use Illuminate\Contracts\Config\Repository;

/**
 * The shape of one section's form: what is accepted and how typed input
 * becomes the value configuration holds.
 */
final class SettingsForm
{
    private const MICRO = 1_000_000;

    private const TIME_OF_DAY = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private readonly Repository $config) {}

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
                SettingType::Text => $setting->nullable
                    ? ['sometimes', 'nullable', 'string', 'regex:'.$setting->pattern]
                    : ['sometimes', 'required', 'string', 'regex:'.$setting->pattern],
                SettingType::Secret => ['sometimes', 'nullable', 'string', 'regex:'.$setting->pattern],
                SettingType::Toggle => ['sometimes', 'required', 'boolean'],
                SettingType::Dollars => ['sometimes', 'required', 'numeric', 'min:0', 'max:1000'],
                SettingType::Weekdays => ['sometimes', 'required', 'array', 'min:1', 'max:7'],
                SettingType::TimeOfDay => ['sometimes', 'required', 'string', 'regex:'.self::TIME_OF_DAY],
                SettingType::Timezone => ['sometimes', 'required', 'string', 'timezone:all'],
            };

            if ($setting->type === SettingType::Terms) {
                $rules[$setting->field.'.*'] = ['string', 'regex:'.$setting->pattern];
            }

            if ($setting->type === SettingType::Weekdays) {
                $rules[$setting->field.'.*'] = ['integer', 'between:1,7', 'distinct'];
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
            $attributes[$setting->field.'.*'] = ($setting->type === SettingType::Weekdays ? 'day in ' : 'term in ').$label;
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
                SettingType::Weekdays => self::weekdays($value),
                SettingType::Text => $setting->nullable && blank($value) ? null : $value,
                default => $value,
            };
        }

        return $values;
    }

    /**
     * Checks that need two fields: a window's end must come after its start.
     * A field left out of the input is taken at its value in force.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, string> field => message
     */
    public function crossFieldErrors(string $group, array $input): array
    {
        $settings = $this->settings($group);
        $byField = [];

        foreach ($settings as $setting) {
            $byField[$setting->field] = $setting;
        }

        $errors = [];

        foreach ($settings as $setting) {
            $earlier = $setting->laterThan === null ? null : ($byField[$setting->laterThan] ?? null);

            if ($earlier === null) {
                continue;
            }

            $end = $input[$setting->field] ?? $this->config->get($setting->key);
            $start = $input[$earlier->field] ?? $this->config->get($earlier->key);

            if (! is_string($start) || ! is_string($end) || preg_match(self::TIME_OF_DAY, $start) !== 1 || preg_match(self::TIME_OF_DAY, $end) !== 1) {
                continue;
            }

            if (strcmp($end, $start) <= 0) {
                $errors[$setting->field] = 'The window must end after it starts, on the same day.';
            }
        }

        return $errors;
    }

    /**
     * @return list<int>
     */
    private static function weekdays(mixed $value): array
    {
        $days = array_values(array_unique(array_map(intval(...), is_array($value) ? $value : [])));
        sort($days);

        return $days;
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
