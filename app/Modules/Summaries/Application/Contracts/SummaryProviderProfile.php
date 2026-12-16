<?php

namespace App\Modules\Summaries\Application\Contracts;

use App\Modules\Summaries\Application\Data\ProviderProfile;

interface SummaryProviderProfile
{
    public function current(): ProviderProfile;
}
