<?php

namespace App\Modules\Settings\Application\Data;

final readonly class SettingsGroupView
{
    /**
     * @param  list<SettingState>  $settings
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public array $settings,
    ) {}
}
