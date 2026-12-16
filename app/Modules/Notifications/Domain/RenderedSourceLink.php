<?php

namespace App\Modules\Notifications\Domain;

/**
 * Active board source link attached to a vacancy cluster notification.
 */
final readonly class RenderedSourceLink
{
    public function __construct(
        public string $sourceLabel,
        public string $url,
    ) {}
}
