<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\NewNotificationRule;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Domain\DeliveryMode;

interface NotificationRuleRepository
{
    public function create(NewNotificationRule $rule): NotificationRuleRecord;

    public function findForUser(string $userId, string $ruleId): ?NotificationRuleRecord;

    /**
     * @return list<NotificationRuleRecord>
     */
    public function forUser(string $userId): array;

    /**
     * @return list<NotificationRuleRecord>
     */
    public function activeMatchRulesForPreset(string $userId, string $rolePresetId): array;

    /**
     * @return list<NotificationRuleRecord>
     */
    public function activeSourceHealthRules(): array;

    /**
     * @return list<NotificationRuleRecord>
     */
    public function activeRulesByDeliveryMode(DeliveryMode $mode): array;

    public function update(NotificationRuleRecord $rule): NotificationRuleRecord;

    public function deleteForUser(string $userId, string $ruleId): bool;
}
