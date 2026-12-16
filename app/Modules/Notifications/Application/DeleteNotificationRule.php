<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Domain\RuleNotFound;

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
