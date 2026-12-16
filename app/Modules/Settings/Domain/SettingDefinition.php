<?php

namespace App\Modules\Settings\Domain;

/**
 * One value the owner may change in the app. `key` is the configuration key a
 * saved value replaces; `env` is the variable that supplies it otherwise.
 */
final readonly class SettingDefinition
{
    /**
     * @param  string|null  $pattern  For text, secrets and each search term.
     * @param  string|null  $policySource  The source whose policy allowlist is built from this list.
     */
    public function __construct(
        public string $field,
        public string $key,
        public string $env,
        public SettingGroup $group,
        public SettingType $type,
        public string $label,
        public ?string $section = null,
        public ?string $help = null,
        public ?int $min = null,
        public ?int $max = null,
        public ?string $pattern = null,
        public bool $lowercase = false,
        public ?string $policySource = null,
    ) {}
}
