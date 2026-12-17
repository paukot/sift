<?php

namespace App\Modules\Settings\Domain;

/**
 * One value the admin may change in the app. `key` is the configuration key a
 * saved value replaces; `env` is the variable that supplies it otherwise.
 */
final readonly class SettingDefinition
{
    /** The policySource of a setting that every source's policy is built from. */
    public const ALL_SOURCES = '*';

    /**
     * @param  string|null  $pattern  For text, secrets and each search term.
     * @param  string|null  $policySource  The source whose policy is built from this value, or ALL_SOURCES.
     * @param  array<string, bool>  $visibleWhen  Toggle field => the value it must have for this field to be shown.
     * @param  string|null  $laterThan  For a time of day: the field of the same section it must come after.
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
        public array $visibleWhen = [],
        public ?string $laterThan = null,
        public bool $nullable = false,
    ) {}
}
