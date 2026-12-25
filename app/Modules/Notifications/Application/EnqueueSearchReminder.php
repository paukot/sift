<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Workflow\Application\Contracts\FollowUpSettings;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\SearchReminder;
use App\Modules\Workflow\Application\ReadSearchReminders;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Once a day, at the hour the user chose in their own timezone, sends what in
 * their search needs attention, and nothing when nothing does. The user picked
 * the hour, so quiet hours do not apply. Only titles, companies and dates go
 * out: never a note or a next action the user typed.
 */
final readonly class EnqueueSearchReminder
{
    /** How many of each group are named; the rest are counted. */
    private const NAMED_PER_SECTION = 4;

    public function __construct(
        private ReadSearchReminders $reminders,
        private FollowUpSettings $settings,
        private NotificationChannelRepository $channels,
        private NotificationOutboxRepository $outbox,
        private ClusterNotificationDataLoader $context,
        private NotificationJobDispatcher $dispatcher,
    ) {}

    /**
     * @return int how many messages were queued
     */
    public function __invoke(NotificationRuleRecord $rule, DateTimeImmutable $now): int
    {
        $local = $now->setTimezone($this->settings->of($rule->userId)->timezone);

        if ((int) $local->format('G') !== $rule->digestHour) {
            return 0;
        }

        $channel = $this->channels->findForUser($rule->userId, $rule->channelId);

        if ($channel === null || ! $channel->enabled) {
            return 0;
        }

        $reminders = ($this->reminders)($rule->userId, $this->outbox->lastCreatedAtForRule($rule->id) ?? $rule->createdAt);

        if ($reminders->isEmpty()) {
            return 0;
        }

        $day = $local->format('Y-m-d');
        $inserted = $this->outbox->insertIfAbsent(new NewOutboxItem(
            id: (string) Str::uuid7(),
            userId: $rule->userId,
            channelId: $channel->id,
            ruleId: $rule->id,
            clusterId: null,
            presetVersionId: null,
            sourceCode: null,
            eventType: NotificationEventType::SearchReminder,
            eventVersion: $day,
            idempotencyKey: IdempotencyKey::forDigest($rule->userId, $channel->id, $rule->id, $rule->deliveryMode, $day),
            status: OutboxStatus::Pending,
            payload: [
                'title' => 'Your job search, '.$local->format('j M'),
                'sections' => array_values(array_filter([
                    $this->section('Follow up', 'due', $reminders->followUps),
                    $this->section('Closing soon', 'open until', $reminders->closing),
                    $this->section('Taken down since you applied', 'gone since', $reminders->takenDown),
                ])),
                'app_url' => route('dashboard'),
            ],
            notBefore: $now,
        ));

        if ($inserted === null) {
            return 0;
        }

        $this->dispatcher->dispatch($inserted->id);

        return 1;
    }

    /**
     * @param  list<SearchReminder>  $reminders
     * @return array<string, mixed>|null
     */
    private function section(string $heading, string $when, array $reminders): ?array
    {
        if ($reminders === []) {
            return null;
        }

        return [
            'heading' => $heading,
            'total' => count($reminders),
            'items' => array_map(fn (SearchReminder $reminder): array => [
                'title' => $reminder->title,
                'company' => $reminder->company ?? 'Employer unknown',
                'when' => $when.' '.(new DateTimeImmutable($reminder->on))->format('j M'),
                'url' => $reminder->kind === ApplicationRow::SIFT ? route('clusters.show', $reminder->id) : route('applications.index', ['kind' => ApplicationRow::MANUAL]),
                // Not shown. Revoking a source finds the messages that name its listings by these.
                'source_links' => $reminder->kind === ApplicationRow::SIFT ? $this->context->activeSourceLinks($reminder->id) : [],
            ], array_slice($reminders, 0, self::NAMED_PER_SECTION)),
        ];
    }
}
