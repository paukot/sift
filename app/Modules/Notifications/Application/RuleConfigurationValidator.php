<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\QuietHoursWindow;
use InvalidArgumentException;

/**
 * Validates notification rule invariants shared between creation and updates.
 */
final readonly class RuleConfigurationValidator
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private PresetRepository $presets,
    ) {}

    /**
     * @param  list<NotificationEventType>  $eventTypes
     */
    public function validate(
        string $userId,
        string $channelId,
        ?string $rolePresetId,
        array $eventTypes,
        int $minScore,
        int $digestHour,
        string $quietHoursStart,
        string $quietHoursEnd,
        string $quietHoursTimezone,
        int $maxImmediatePerHour,
        int $maxImmediatePerDay,
        int $materialChangeCooldownMinutes,
        DeliveryMode $deliveryMode,
    ): void {
        $channel = $this->channels->findForUser($userId, $channelId);
        if ($channel === null) {
            throw ChannelConfigurationInvalid::because('Notification channel was not found.');
        }

        if ($eventTypes === []) {
            throw ChannelConfigurationInvalid::because('At least one event type is required.');
        }

        $hasSourceHealth = in_array(NotificationEventType::SourceHealth, $eventTypes, true);
        if ($hasSourceHealth && count($eventTypes) > 1) {
            throw ChannelConfigurationInvalid::because('Source health rules must be configured separately from job alert rules.');
        }

        if ($hasSourceHealth && $rolePresetId !== null) {
            throw ChannelConfigurationInvalid::because('Source health rules cannot target a role preset.');
        }

        $isReminder = in_array(NotificationEventType::SearchReminder, $eventTypes, true);
        if ($isReminder && (count($eventTypes) > 1 || $rolePresetId !== null)) {
            throw ChannelConfigurationInvalid::because('The daily reminder is a rule of its own and takes no role preset.');
        }

        if ($isReminder && $deliveryMode !== DeliveryMode::DailyDigest) {
            throw ChannelConfigurationInvalid::because('The daily reminder is sent once a day.');
        }

        if (! $hasSourceHealth && ! $isReminder) {
            if ($rolePresetId === null) {
                throw ChannelConfigurationInvalid::because('Job notification rules require a role preset.');
            }

            $preset = $this->presets->find($rolePresetId);
            if ($preset === null || $preset->ownerUserId !== $userId) {
                throw ChannelConfigurationInvalid::because('Selected role preset was not found.');
            }
        }

        if ($minScore < 0 || $minScore > 100) {
            throw ChannelConfigurationInvalid::because('Minimum score must be between 0 and 100.');
        }

        if ($digestHour < 0 || $digestHour > 23) {
            throw ChannelConfigurationInvalid::because('Digest hour must be between 0 and 23.');
        }

        if ($maxImmediatePerHour < 1 || $maxImmediatePerDay < 1) {
            throw ChannelConfigurationInvalid::because('Immediate rate limits must be at least 1.');
        }

        if ($materialChangeCooldownMinutes < 0) {
            throw ChannelConfigurationInvalid::because('Material-change cooldown cannot be negative.');
        }

        try {
            new QuietHoursWindow($quietHoursStart, $quietHoursEnd, $quietHoursTimezone);
        } catch (InvalidArgumentException $exception) {
            throw ChannelConfigurationInvalid::because($exception->getMessage());
        }
    }
}
