<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Contracts\SourceHealthNotificationEnqueuer;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\SourceHealthTrigger;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Domain\QuietHoursWindow;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * Enqueues sustained source-health warning notifications separately from job alerts (docs/07, section 9).
 */
final readonly class EnqueueSourceHealthNotifications implements SourceHealthNotificationEnqueuer
{
    public function __construct(
        private NotificationRuleRepository $rules,
        private NotificationChannelRepository $channels,
        private NotificationOutboxRepository $outbox,
        private SourceCatalog $sources,
        private NotificationJobDispatcher $dispatcher,
        private Clock $clock,
    ) {}

    public function enqueueCircuitOpened(SourceHealthTrigger $trigger): int
    {
        $rules = $this->rules->activeSourceHealthRules();
        if ($rules === []) {
            return 0;
        }

        $now = $this->clock->now()->toDateTimeImmutable();
        $windowBucket = $now->format('YmdH');
        $source = $this->sources->find($trigger->sourceCode);
        $sourceName = $source !== null ? $source->name : $trigger->sourceCode;

        $cooldownSummary = $trigger->requiresManualReset
            ? 'Manual reset required in Operations before polling resumes.'
            : sprintf('Automatic cooldown of %d seconds before next probe.', $trigger->cooldownSeconds ?? 0);

        $enqueued = 0;

        foreach ($rules as $rule) {
            $channel = $this->channels->findForUser($rule->userId, $rule->channelId);
            if ($channel === null || ! $channel->enabled) {
                continue;
            }

            $status = OutboxStatus::Pending;
            $notBefore = $now;
            $dispatchNow = true;

            if ($rule->quietHoursEnabled) {
                $window = new QuietHoursWindow($rule->quietHoursStart, $rule->quietHoursEnd, $rule->quietHoursTimezone);
                if ($window->isQuiet($now)) {
                    $status = OutboxStatus::DeferredQuietHours;
                    $notBefore = $window->nextAllowedAt($now);
                    $dispatchNow = false;
                }
            }

            $inserted = $this->outbox->insertIfAbsent(new NewOutboxItem(
                id: (string) Str::uuid7(),
                userId: $rule->userId,
                channelId: $channel->id,
                ruleId: $rule->id,
                clusterId: null,
                presetVersionId: null,
                sourceCode: $trigger->sourceCode,
                eventType: NotificationEventType::SourceHealth,
                eventVersion: $windowBucket,
                idempotencyKey: IdempotencyKey::forSourceHealth($rule->userId, $channel->id, $trigger->sourceCode, $windowBucket),
                status: $status,
                payload: [
                    'source_code' => $trigger->sourceCode,
                    'source_name' => $sourceName,
                    'circuit_state' => $trigger->circuitState,
                    'reason' => $trigger->reason,
                    'consecutive_failures' => $trigger->consecutiveFailures,
                    'cooldown_summary' => $cooldownSummary,
                    'app_source_url' => url('/operations/sources/'.$trigger->sourceCode),
                ],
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
}
