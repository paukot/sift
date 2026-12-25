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
        $minutes = (int) ceil(($trigger->cooldownSeconds ?? 0) / 60);

        return $this->enqueue($trigger->sourceCode, 'open', [
            'circuit_state' => $trigger->circuitState,
            'reason' => $trigger->reason,
            'consecutive_failures' => $trigger->consecutiveFailures,
            'cooldown_summary' => sprintf('Paused for %d minutes, then one probe run. Every failed probe doubles the pause; no reset is needed.', $minutes),
        ]);
    }

    public function enqueueRecovered(string $sourceCode): int
    {
        return $this->enqueue($sourceCode, 'recovered', [
            'circuit_state' => 'recovered',
            'reason' => 'A probe run read the source again.',
            'consecutive_failures' => 0,
            'cooldown_summary' => 'None. Polling is back on its normal schedule.',
        ]);
    }

    /**
     * @param  array{circuit_state: string, reason: string, consecutive_failures: int, cooldown_summary: string}  $fields
     */
    private function enqueue(string $sourceCode, string $kind, array $fields): int
    {
        $rules = $this->rules->activeSourceHealthRules();
        if ($rules === []) {
            return 0;
        }

        $now = $this->clock->now()->toDateTimeImmutable();
        $windowBucket = $now->format('YmdH').($kind === 'open' ? '' : '-'.$kind);
        $source = $this->sources->find($sourceCode);
        $sourceName = $source !== null ? $source->name : $sourceCode;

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
                sourceCode: $sourceCode,
                eventType: NotificationEventType::SourceHealth,
                eventVersion: $windowBucket,
                idempotencyKey: IdempotencyKey::forSourceHealth($rule->userId, $channel->id, $sourceCode, $windowBucket),
                status: $status,
                payload: [
                    'source_code' => $sourceCode,
                    'source_name' => $sourceName,
                    ...$fields,
                    'app_source_url' => url('/operations/sources/'.$sourceCode),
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
