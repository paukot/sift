<?php

namespace App\Modules\Matching\Application\Data;

/**
 * The user who owns presets, with the tenant they belong to.
 */
final readonly class PresetOwner
{
    public function __construct(
        public string $userId,
        public string $tenantId,
    ) {}
}
