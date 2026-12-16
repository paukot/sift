<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;

/**
 * Deletes an owner's notification rule.
 */
final readonly class DeleteNotificationRule
{
    public function __construct(private NotificationRuleRepository $rules) {}

    public function __invoke(string $userId, string $ruleId): void
    {
        if (! $this->rules->deleteForUser($userId, $ruleId)) {
            throw RuleNotFound::withId($ruleId);
        }
    }
}
