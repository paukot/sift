<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\NewNotificationRule;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use Illuminate\Support\Str;

/**
 * Creates a notification routing, quiet-hours, and rate-control rule.
 */
final readonly class CreateNotificationRule
{
    public function __construct(
        private NotificationRuleRepository $rules,
        private RuleConfigurationValidator $validator,
    ) {}

    /**
     * @param  list<NotificationEventType>  $eventTypes
     */
    public function __invoke(
        string $userId,
        string $channelId,
        ?string $rolePresetId,
        array $eventTypes,
        int $minScore,
        DeliveryMode $deliveryMode = DeliveryMode::Immediate,
        int $digestHour = 8,
        bool $quietHoursEnabled = true,
        string $quietHoursStart = '22:00',
        string $quietHoursEnd = '07:00',
        string $quietHoursTimezone = 'Europe/Warsaw',
        int $maxImmediatePerHour = 5,
        int $maxImmediatePerDay = 20,
        int $materialChangeCooldownMinutes = 360,
        bool $enabled = true,
    ): NotificationRuleRecord {
        $this->validator->validate(
            userId: $userId,
            channelId: $channelId,
            rolePresetId: $rolePresetId,
            eventTypes: $eventTypes,
            minScore: $minScore,
            digestHour: $digestHour,
            quietHoursStart: $quietHoursStart,
            quietHoursEnd: $quietHoursEnd,
            quietHoursTimezone: $quietHoursTimezone,
            maxImmediatePerHour: $maxImmediatePerHour,
            maxImmediatePerDay: $maxImmediatePerDay,
            materialChangeCooldownMinutes: $materialChangeCooldownMinutes,
        );

        return $this->rules->create(new NewNotificationRule(
            id: (string) Str::uuid7(),
            userId: $userId,
            rolePresetId: $rolePresetId,
            channelId: $channelId,
            eventTypes: $eventTypes,
            minScore: $minScore,
            deliveryMode: $deliveryMode,
            digestHour: $digestHour,
            quietHoursEnabled: $quietHoursEnabled,
            quietHoursStart: $quietHoursStart,
            quietHoursEnd: $quietHoursEnd,
            quietHoursTimezone: $quietHoursTimezone,
            maxImmediatePerHour: $maxImmediatePerHour,
            maxImmediatePerDay: $maxImmediatePerDay,
            materialChangeCooldownMinutes: $materialChangeCooldownMinutes,
            enabled: $enabled,
        ));
    }
}
