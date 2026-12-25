<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;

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
     * @param  list<NotificationEventType|string>  $eventTypes
     */
    public function __invoke(
        string $userId,
        string $ruleId,
        string $channelId,
        ?string $rolePresetId,
        array $eventTypes,
        int $minScore,
        DeliveryMode|string $deliveryMode,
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

        $resolvedEventTypes = array_map(
            static fn (NotificationEventType|string $type): NotificationEventType => is_string($type) ? NotificationEventType::from($type) : $type,
            $eventTypes,
        );
        $resolvedMode = is_string($deliveryMode) ? DeliveryMode::from($deliveryMode) : $deliveryMode;

        $this->validator->validate(
            userId: $userId,
            channelId: $channelId,
            rolePresetId: $rolePresetId,
            eventTypes: $resolvedEventTypes,
            minScore: $minScore,
            digestHour: $digestHour,
            quietHoursStart: $quietHoursStart,
            quietHoursEnd: $quietHoursEnd,
            quietHoursTimezone: $quietHoursTimezone,
            maxImmediatePerHour: $maxImmediatePerHour,
            maxImmediatePerDay: $maxImmediatePerDay,
            materialChangeCooldownMinutes: $materialChangeCooldownMinutes,
            deliveryMode: $resolvedMode,
        );

        return $this->rules->update(new NotificationRuleRecord(
            id: $existing->id,
            userId: $existing->userId,
            rolePresetId: $rolePresetId,
            channelId: $channelId,
            eventTypes: $resolvedEventTypes,
            minScore: $minScore,
            deliveryMode: $resolvedMode,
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
