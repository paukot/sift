<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\PresetTemplate;

/**
 * The preset templates the application ships, in a fixed order.
 */
interface PresetTemplateSource
{
    /**
     * @return list<PresetTemplate>
     */
    public function all(): array;
}
