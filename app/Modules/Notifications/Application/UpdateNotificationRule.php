<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\RuleNotFound;

/**
 * Updates an existing notification rule after validating channel, preset, quiet hours, and limits.
 */
final readonly class UpdateNotificationRule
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
        string $ruleId,
        string $channelId,
        ?string $rolePresetId,
        array $eventTypes,
        int $minScore,
        DeliveryMode $deliveryMode,
        int $digestHour,
        bool $quietHoursEnabled,
        string $quietHoursStart,
        string $quietHoursEnd,
        string $quietHoursTimezone,
        int $maxImmediatePerHour,
        int $maxImmediatePerDay,
        int $materialChangeCooldownMinutes,
        bool $enabled,
    ): NotificationRuleRecord {
        $existing = $this->rules->findForUser($userId, $ruleId);
        if ($existing === null) {
            throw RuleNotFound::withId($ruleId);
        }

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

        return $this->rules->update(new NotificationRuleRecord(
            id: $existing->id,
            userId: $existing->userId,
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
            createdAt: $existing->createdAt,
            updatedAt: $existing->updatedAt,
        ));
    }
}
