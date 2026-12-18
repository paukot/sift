<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\DiscordBotInvite;

/**
 * Aggregated notifications view model passed from Application to Presentation.
 */
final readonly class NotificationsIndexView
{
    /**
     * @param  list<NotificationChannelRecord>  $channels
     * @param  list<NotificationRuleRecord>  $rules
     * @param  list<array{id: string, name: string, enabled: bool, archived: bool}>  $presets
     * @param  list<array{item: OutboxItemRecord, attempts: list<DeliveryAttemptRecord>}>  $outbox
     */
    public function __construct(
        public array $channels,
        public array $rules,
        public array $presets,
        public array $outbox,
        public int $outboxTotal,
        public int $outboxPage,
        public int $outboxPerPage,
        public bool $fakeMode,
        public ?DiscordBotInvite $botInvite = null,
    ) {}
}
