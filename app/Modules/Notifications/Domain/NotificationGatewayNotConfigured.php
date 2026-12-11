<?php

namespace App\Modules\Notifications\Domain;

use LogicException;

/**
 * Raised when the application asks for a notification gateway while the fake
 * Discord gateway is disabled and no real gateway is bound.
 */
final class NotificationGatewayNotConfigured extends LogicException
{
    public static function fakeDisabledAndNoRealGateway(): self
    {
        return new self(
            'No notification gateway is bound: the fake Discord gateway is disabled (sift.fakes.discord) '
            .'and no real gateway exists in this release. Set SIFT_FAKE_DISCORD=true or bind a real NotificationGateway.'
        );
    }
}
