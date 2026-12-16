<?php

namespace App\Modules\Settings\Application\Data;

final readonly class SettingState
{
    /**
     * @param  string|int|float|bool|list<int>|null  $value
     * @param  'saved'|'env'|'default'  $origin
     * @param  array<string, bool>  $visibleWhen  Toggle field => the value it must have for this field to be shown.
     */
    public function __construct(
        public string $field,
        public string $label,
        public string $type,
        public ?string $section,
        public ?string $help,
        public string|int|float|bool|array|null $value,
        public bool $isSet,
        public string $origin,
        public array $visibleWhen = [],
    ) {}
}
