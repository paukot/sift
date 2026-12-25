<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\DigestCandidateReader;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\DigestCandidate;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Domain\QuietHoursWindow;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;

/**
 * Builds hourly batch and daily digest outbox entries for qualifying clusters (docs/07, sections 6 to 9),
 * and the daily reminder about the user's own search.
 */
final readonly class BuildNotificationDigests
{
    public function __construct(
        private NotificationRuleRepository $rules,
        private NotificationChannelRepository $channels,
        private NotificationOutboxRepository $outbox,
        private DigestCandidateReader $candidates,
        private ClusterNotificationDataLoader $contextLoader,
        private NotificationJobDispatcher $dispatcher,
        private Clock $clock,
        private BlockedEmployers $blocked,
        private EnqueueSearchReminder $searchReminder,
    ) {}

    public function __invoke(?DateTimeImmutable $nowOverride = null): int
    {
        $now = $nowOverride ?? $this->clock->now()->toDateTimeImmutable();
        $enqueued = 0;

        foreach ($this->rules->activeRulesByDeliveryMode(DeliveryMode::HourlyBatch) as $rule) {
            $enqueued += $this->buildHourlyBatch($rule, $now);
        }

        foreach ($this->rules->activeRulesByDeliveryMode(DeliveryMode::DailyDigest) as $rule) {
            $enqueued += $rule->acceptsEventType(NotificationEventType::SearchReminder)
                ? ($this->searchReminder)($rule, $now)
                : $this->buildDailyDigest($rule, $now);
        }

        return $enqueued;
    }

    private function buildHourlyBatch(NotificationRuleRecord $rule, DateTimeImmutable $now): int
    {
        if (! $rule->acceptsEventType(NotificationEventType::HourlyBatch) && ! $rule->acceptsEventType(NotificationEventType::NewMatch)) {
            return 0;
        }

        return $this->enqueueDigest(
            rule: $rule,
            eventType: NotificationEventType::HourlyBatch,
            title: 'Hourly Batch',
            windowBucket: $now->format('Y-m-d-H'),
            windowLabel: $now->format('Y-m-d H:00').' UTC',
            since: $now->modify('-1 hour'),
            now: $now,
        );
    }

    private function buildDailyDigest(NotificationRuleRecord $rule, DateTimeImmutable $now): int
    {
        if (! $rule->acceptsEventType(NotificationEventType::DailyDigest) && ! $rule->acceptsEventType(NotificationEventType::NewMatch)) {
            return 0;
        }

        $local = $now->setTimezone(new DateTimeZone($rule->quietHoursTimezone));
        if ((int) $local->format('G') !== $rule->digestHour) {
            return 0;
        }

        return $this->enqueueDigest(
            rule: $rule,
            eventType: NotificationEventType::DailyDigest,
            title: 'Daily Digest',
            windowBucket: $local->format('Y-m-d'),
            windowLabel: $local->format('Y-m-d'),
            since: $now->modify('-24 hours'),
            now: $now,
        );
    }

    private function enqueueDigest(
        NotificationRuleRecord $rule,
        NotificationEventType $eventType,
        string $title,
        string $windowBucket,
        string $windowLabel,
        DateTimeImmutable $since,
        DateTimeImmutable $now,
    ): int {
        $channel = $this->channels->findForUser($rule->userId, $rule->channelId);
        if ($channel === null || ! $channel->enabled) {
            return 0;
        }

        $qualifying = $this->candidates->qualifyingSince(
            userId: $rule->userId,
            rolePresetId: $rule->rolePresetId,
            minScore: $rule->minScore,
            since: $since,
            limit: 10,
            excludedEmployerIds: array_keys($this->blocked->blockIdsByEmployerId($rule->userId)),
        );

        if ($qualifying['total'] === 0) {
            return 0;
        }

        $items = array_map(fn (DigestCandidate $candidate): array => [
            'score' => $candidate->score,
            'preset_name' => $candidate->presetName,
            'title' => $candidate->title,
            'employer' => $candidate->employerName,
            'salary_context' => $this->formatCandidateSalary($candidate),
            'source_links' => $this->contextLoader->activeSourceLinks($candidate->clusterId),
            'app_cluster_url' => url('/clusters/'.$candidate->clusterId),
        ], $qualifying['items']);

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
            sourceCode: null,
            eventType: $eventType,
            eventVersion: $windowBucket,
            idempotencyKey: IdempotencyKey::forDigest($rule->userId, $channel->id, $rule->id, $rule->deliveryMode, $windowBucket),
            status: $status,
            payload: [
                'title' => $title,
                'window_label' => $windowLabel,
                'items' => $items,
                'total_count' => $qualifying['total'],
                'app_feed_url' => url('/feed'),
            ],
            notBefore: $notBefore,
        ));

        if ($inserted === null) {
            return 0;
        }

        if ($dispatchNow) {
            $this->dispatcher->dispatch($inserted->id);
        }

        return 1;
    }

    private function formatCandidateSalary(DigestCandidate $candidate): string
    {
        if ($candidate->salaryMaxMinor === null || $candidate->salaryCurrency === null) {
            return 'Salary not disclosed';
        }

        $amount = $candidate->salaryMaxMinor % 100 === 0
            ? number_format(intdiv($candidate->salaryMaxMinor, 100), 0, '.', '')
            : number_format($candidate->salaryMaxMinor / 100, 2, '.', '');

        $period = $candidate->salaryPeriod ?? 'month';

        return sprintf('up to %s %s/%s', $amount, $candidate->salaryCurrency, $period);
    }
}
