<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\PresetSummary;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\NotificationsIndexView;
use App\Modules\Notifications\Domain\DiscordBotInvite;

/**
 * Loads channels, rules, presets, and one page of the outbox diagnostics for the notifications page.
 */
final readonly class GetNotificationsOverview
{
    public const OUTBOX_PER_PAGE = 25;

    public function __construct(
        private NotificationChannelRepository $channels,
        private NotificationRuleRepository $rules,
        private NotificationOutboxRepository $outbox,
        private PresetRepository $presets,
    ) {}

    public function __invoke(string $userId, int $outboxPage = 1, int $outboxPerPage = self::OUTBOX_PER_PAGE): NotificationsIndexView
    {
        $outboxTotal = $this->outbox->countForUser($userId);
        $outboxPage = min(max(1, $outboxPage), max(1, (int) ceil($outboxTotal / max(1, $outboxPerPage))));
        $channels = $this->channels->forUser($userId);
        $rules = $this->rules->forUser($userId);

        $presets = array_map(
            static fn (PresetSummary $preset): array => [
                'id' => $preset->id,
                'name' => $preset->name,
                'enabled' => $preset->enabled,
                'archived' => $preset->isArchived(),
            ],
            // Archived presets too, so a rule that still points at one keeps its name.
            $this->presets->forOwner($userId, includeArchived: true),
        );

        $outbox = [];
        foreach ($this->outbox->recentForUser($userId, $outboxPerPage, ($outboxPage - 1) * $outboxPerPage) as $item) {
            $outbox[] = [
                'item' => $item,
                'attempts' => $this->outbox->attemptsForOutbox($item->id),
            ];
        }

        $applicationId = config('sift.discord.application_id');

        return new NotificationsIndexView(
            channels: $channels,
            rules: $rules,
            presets: $presets,
            outbox: $outbox,
            outboxTotal: $outboxTotal,
            outboxPage: $outboxPage,
            outboxPerPage: $outboxPerPage,
            fakeMode: config()->boolean('sift.fakes.discord'),
            botInvite: DiscordBotInvite::fromApplicationId(is_string($applicationId) ? $applicationId : null),
        );
    }
}
