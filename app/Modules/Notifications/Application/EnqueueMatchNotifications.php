<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\MatchNotificationEnqueuer;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\MatchNotificationTrigger;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Domain\QuietHoursWindow;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * Enqueues cluster-level match or material-change outbox entries atomically
 * with the qualifying match transaction (docs/07, sections 7 to 9). Nothing is
 * enqueued for a company the user has blocked.
 */
final readonly class EnqueueMatchNotifications implements MatchNotificationEnqueuer
{
    public function __construct(
        private NotificationRuleRepository $rules,
        private NotificationChannelRepository $channels,
        private NotificationOutboxRepository $outbox,
        private ClusterNotificationDataLoader $contextLoader,
        private NotificationJobDispatcher $dispatcher,
        private Clock $clock,
        private BlockedEmployers $blocked,
    ) {}

    public function enqueueForMatch(MatchNotificationTrigger $trigger): int
    {
        $rules = $this->rules->activeMatchRulesForPreset($trigger->userId, $trigger->presetId);
        if ($rules === []) {
            return 0;
        }

        $now = $this->clock->now()->toDateTimeImmutable();
        $hasPriorNewMatch = $this->outbox->hasNotificationForClusterAndPreset(
            $trigger->userId,
            $trigger->clusterId,
            $trigger->presetVersionId,
        );

        if (! $hasPriorNewMatch) {
            $eventType = NotificationEventType::NewMatch;
            $eventVersion = '1';
        } elseif ($trigger->hasMaterialChange) {
            $eventType = NotificationEventType::MaterialChange;
            $eventVersion = $trigger->changeEventVersion;
        } else {
            return 0;
        }

        $context = null;
        $enqueued = 0;

        foreach ($rules as $rule) {
            if ($trigger->score < $rule->minScore || ! $rule->acceptsEventType($eventType)) {
                continue;
            }

            if ($rule->deliveryMode !== DeliveryMode::Immediate) {
                continue;
            }

            $channel = $this->channels->findForUser($trigger->userId, $rule->channelId);
            if ($channel === null || ! $channel->enabled) {
                continue;
            }

            $idempotencyKey = IdempotencyKey::forMatch(
                userId: $trigger->userId,
                channelId: $channel->id,
                clusterId: $trigger->clusterId,
                presetVersionId: $trigger->presetVersionId,
                eventType: $eventType,
                eventVersion: $eventVersion,
            );

            $status = OutboxStatus::Pending;
            $notBefore = $now;
            $dispatchNow = true;

            if ($eventType === NotificationEventType::MaterialChange && $rule->materialChangeCooldownMinutes > 0) {
                $cooldownSince = $now->modify('-'.$rule->materialChangeCooldownMinutes.' minutes');
                if ($this->outbox->hasRecentMaterialChange($trigger->userId, $channel->id, $trigger->clusterId, $cooldownSince)) {
                    $status = OutboxStatus::SuppressedCooldown;
                    $notBefore = null;
                    $dispatchNow = false;
                }
            }

            if ($status === OutboxStatus::Pending && $rule->quietHoursEnabled) {
                $window = new QuietHoursWindow($rule->quietHoursStart, $rule->quietHoursEnd, $rule->quietHoursTimezone);
                if ($window->isQuiet($now)) {
                    $status = OutboxStatus::DeferredQuietHours;
                    $notBefore = $window->nextAllowedAt($now);
                    $dispatchNow = false;
                }
            }

            if ($status === OutboxStatus::Pending) {
                $hourCount = $this->outbox->countImmediateSince($trigger->userId, $channel->id, $now->modify('-1 hour'));
                $dayCount = $this->outbox->countImmediateSince($trigger->userId, $channel->id, $now->modify('-24 hours'));

                if ($hourCount >= $rule->maxImmediatePerHour) {
                    $notBefore = $now->modify('+1 hour');
                    $dispatchNow = false;
                } elseif ($dayCount >= $rule->maxImmediatePerDay) {
                    $notBefore = $now->modify('+24 hours');
                    $dispatchNow = false;
                }
            }

            if ($context === null) {
                $context = $this->contextLoader->loadMatchContext($trigger->clusterId);

                if ($context === null) {
                    continue;
                }

                if ($this->isBlocked($trigger->userId, $context['employer_id'])) {
                    return 0;
                }
            }

            $payload = [
                'score' => $trigger->score,
                'preset_name' => $trigger->presetName,
                'title' => $context['title'],
                'employer' => $context['employer'],
                'work_mode' => $context['work_mode'],
                'location' => $context['location'],
                'salary_context' => $context['salary_context'],
                'seniority' => $context['seniority'],
                'reasons' => $trigger->reasons,
                'changed_summary' => $eventType === NotificationEventType::MaterialChange
                    ? 'Material listing update detected at '.$now->format('Y-m-d H:i').' UTC'
                    : 'Qualifying match detected at '.$now->format('Y-m-d H:i').' UTC',
                'ai_summary' => null,
                'source_links' => $context['source_links'],
                'app_cluster_url' => $context['app_cluster_url'],
            ];

            $inserted = $this->outbox->insertIfAbsent(new NewOutboxItem(
                id: (string) Str::uuid7(),
                userId: $trigger->userId,
                channelId: $channel->id,
                ruleId: $rule->id,
                clusterId: $trigger->clusterId,
                presetVersionId: $trigger->presetVersionId,
                sourceCode: null,
                eventType: $eventType,
                eventVersion: $eventVersion,
                idempotencyKey: $idempotencyKey,
                status: $status,
                payload: $payload,
                notBefore: $notBefore,
            ));

            if ($inserted !== null) {
                $enqueued++;

                if ($dispatchNow) {
                    $this->dispatcher->dispatch($inserted->id);
                }
            }
        }

        return $enqueued;
    }

    private function isBlocked(string $userId, ?string $employerId): bool
    {
        return $employerId !== null && isset($this->blocked->blockIdsByEmployerId($userId)[$employerId]);
    }
}
