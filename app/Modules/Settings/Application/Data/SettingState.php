<?php

namespace App\Modules\Settings\Application\Data;

final readonly class SettingState
{
    /**
     * @param  'saved'|'env'|'default'  $origin
     */
    public function __construct(
        public string $field,
        public string $label,
        public string $type,
        public ?string $section,
        public ?string $help,
        public string|int|float|bool|null $value,
        public bool $isSet,
        public string $origin,
    ) {}
}
