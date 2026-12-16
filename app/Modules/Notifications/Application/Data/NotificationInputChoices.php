<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;

/**
 * Enumerated string choices exposed cleanly from Application to Presentation form validators.
 */
final class NotificationInputChoices
{
    /** Events about operating Sift, which only the admin may subscribe to. */
    public const OPERATOR_EVENT_TYPES = ['source_health'];

    /**
     * @return list<string>
     */
    public static function channelTypes(): array
    {
        return array_map(static fn (ChannelType $case): string => $case->value, ChannelType::cases());
    }

    /**
     * @return list<string>
     */
    public static function eventTypes(): array
    {
        return array_map(static fn (NotificationEventType $case): string => $case->value, NotificationEventType::cases());
    }

    /**
     * @return list<string>
     */
    public static function deliveryModes(): array
    {
        return array_map(static fn (DeliveryMode $case): string => $case->value, DeliveryMode::cases());
    }
}
