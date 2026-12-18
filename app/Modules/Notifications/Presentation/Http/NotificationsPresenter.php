<?php

namespace App\Modules\Notifications\Presentation\Http;

use App\Modules\Notifications\Application\Data\DeliveryAttemptRecord;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Application\Data\NotificationsIndexView;
use App\Modules\Notifications\Application\Data\OutboxItemRecord;
use App\Shared\Presentation\PageSize;
use App\Shared\Presentation\Pagination;

/**
 * Formats NotificationsIndexView into sanitized Inertia props (never exposing secrets or tokens).
 */
final class NotificationsPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function index(NotificationsIndexView $view): array
    {
        $channelNames = [];
        foreach ($view->channels as $channel) {
            $channelNames[$channel->id] = $channel->name;
        }

        $presetNames = [];
        $selectablePresets = [];
        foreach ($view->presets as $preset) {
            $presetNames[$preset['id']] = $preset['archived'] ? "{$preset['name']} (archived)" : $preset['name'];

            if (! $preset['archived']) {
                $selectablePresets[] = ['id' => $preset['id'], 'name' => $preset['name'], 'enabled' => $preset['enabled']];
            }
        }

        return [
            'fakeMode' => $view->fakeMode,
            'botInvite' => $view->botInvite === null ? null : [
                'applicationId' => $view->botInvite->applicationId,
                'installUrl' => $view->botInvite->installUrl,
                'serverUrl' => $view->botInvite->serverUrl,
            ],
            'channels' => array_map(
                static fn (NotificationChannelRecord $channel): array => [
                    'id' => $channel->id,
                    'type' => $channel->type->value,
                    'name' => $channel->name,
                    'discordUserId' => $channel->discordUserId,
                    'discordDmChannelId' => $channel->discordDmChannelId,
                    'hasSecret' => $channel->hasSecret,
                    'isVerified' => $channel->isVerified(),
                    'hasPendingVerification' => $channel->hasPendingVerification,
                    'verificationExpiresAt' => $channel->verificationExpiresAt?->format('c'),
                    'verifiedAt' => $channel->verifiedAt?->format('c'),
                    'enabled' => $channel->enabled,
                    'fallbackChannelId' => $channel->fallbackChannelId,
                    'lastErrorCode' => $channel->lastErrorCode?->value,
                    'lastErrorMessage' => $channel->lastErrorMessage,
                    'lastFailedAt' => $channel->lastFailedAt?->format('c'),
                    'urls' => [
                        'update' => route('notifications.channels.update', $channel->id, false),
                        'destroy' => route('notifications.channels.destroy', $channel->id, false),
                        'verify' => route('notifications.channels.verify', $channel->id, false),
                        'resendVerification' => route('notifications.channels.resend-verification', $channel->id, false),
                        'test' => route('notifications.channels.test', $channel->id, false),
                    ],
                ],
                $view->channels,
            ),
            'rules' => array_map(
                static fn (NotificationRuleRecord $rule): array => [
                    'id' => $rule->id,
                    'channelId' => $rule->channelId,
                    'channelName' => $channelNames[$rule->channelId] ?? 'Unknown channel',
                    'rolePresetId' => $rule->rolePresetId,
                    'presetName' => $rule->rolePresetId !== null ? ($presetNames[$rule->rolePresetId] ?? 'Unknown preset') : null,
                    'eventTypes' => $rule->eventTypeValues(),
                    'minScore' => $rule->minScore,
                    'deliveryMode' => $rule->deliveryMode->value,
                    'digestHour' => $rule->digestHour,
                    'quietHoursEnabled' => $rule->quietHoursEnabled,
                    'quietHoursStart' => $rule->quietHoursStart,
                    'quietHoursEnd' => $rule->quietHoursEnd,
                    'quietHoursTimezone' => $rule->quietHoursTimezone,
                    'maxImmediatePerHour' => $rule->maxImmediatePerHour,
                    'maxImmediatePerDay' => $rule->maxImmediatePerDay,
                    'materialChangeCooldownMinutes' => $rule->materialChangeCooldownMinutes,
                    'enabled' => $rule->enabled,
                    'urls' => [
                        'update' => route('notifications.rules.update', $rule->id, false),
                        'destroy' => route('notifications.rules.destroy', $rule->id, false),
                    ],
                ],
                $view->rules,
            ),
            'presets' => $selectablePresets,
            'outbox' => array_map(
                static function (array $entry) use ($channelNames): array {
                    /** @var OutboxItemRecord $item */
                    $item = $entry['item'];
                    /** @var list<DeliveryAttemptRecord> $attempts */
                    $attempts = $entry['attempts'];
                    $summaryTitle = is_string($item->payload['title'] ?? null)
                        ? $item->payload['title']
                        : $item->eventType->value;

                    $canRetry = $item->canRetry();

                    return [
                        'id' => $item->id,
                        'channelId' => $item->channelId,
                        'channelName' => $channelNames[$item->channelId] ?? 'Unknown channel',
                        'clusterId' => $item->clusterId,
                        'sourceCode' => $item->sourceCode,
                        'eventType' => $item->eventType->value,
                        'status' => $item->status->value,
                        'summaryTitle' => $summaryTitle,
                        'attempts' => $item->attempts,
                        'notBefore' => $item->notBefore?->format('c'),
                        'sentAt' => $item->sentAt?->format('c'),
                        'providerMessageId' => $item->providerMessageId,
                        'lastErrorCode' => $item->lastErrorCode?->value,
                        'lastErrorMessage' => $item->lastErrorMessage,
                        'createdAt' => $item->createdAt->format('c'),
                        'canRetry' => $canRetry,
                        'attemptHistory' => array_map(
                            static fn (DeliveryAttemptRecord $attempt): array => [
                                'id' => $attempt->id,
                                'attemptNumber' => $attempt->attemptNumber,
                                'result' => $attempt->result->value,
                                'httpStatus' => $attempt->httpStatus,
                                'retryAfterSeconds' => $attempt->retryAfterSeconds,
                                'errorCode' => $attempt->errorCode?->value,
                                'sanitizedError' => $attempt->sanitizedError,
                                'finishedAt' => $attempt->finishedAt->format('c'),
                            ],
                            $attempts,
                        ),
                        'urls' => [
                            'retry' => $canRetry ? route('notifications.outbox.retry', $item->id, false) : null,
                            'cluster' => $item->clusterId !== null ? route('clusters.show', $item->clusterId, false) : null,
                            'source' => $item->sourceCode !== null ? route('operations.sources.show', $item->sourceCode, false) : null,
                        ],
                    ];
                },
                $view->outbox,
            ),
            'outboxPagination' => Pagination::numbered(
                $view->outboxPage,
                $view->outboxPerPage,
                $view->outboxTotal,
                count($view->outbox),
                Pagination::urls('notifications.index', [PageSize::PARAMETER => $view->outboxPerPage]),
            ),
            'urls' => [
                'storeChannel' => route('notifications.channels.store', absolute: false),
                'storeRule' => route('notifications.rules.store', absolute: false),
            ],
        ];
    }
}
