<?php

namespace App\Modules\Notifications\Domain;

/**
 * Diagnostic test notification payload (docs/07, section 9).
 */
final readonly class RenderedTestPayload
{
    public function __construct(
        public string $channelName,
        public string $sentAtIso,
        public string $appNotificationsUrl,
    ) {}
}
