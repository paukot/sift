<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\DeliveryResult;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;

/**
 * Delivers one deterministic NotificationMessage to a specific configured channel.
 */
interface ChannelDeliveryTransport
{
    /**
     * @throws ChannelDeliveryFailed
     */
    public function deliver(NotificationChannelRecord $channel, NotificationMessage $message): DeliveryResult;
}
