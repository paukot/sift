<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\PresetMatch;

/**
 * An eligible current evaluation together with the user whose preset made it.
 */
final readonly class ClusterMatch
{
    public function __construct(
        public string $ownerUserId,
        public PresetMatch $match,
    ) {}
}
