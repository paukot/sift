<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Application\Data\OutboxItemRecord;
use App\Modules\Notifications\Domain\DiscordMessageRenderer;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\RenderedDigestItem;
use App\Modules\Notifications\Domain\RenderedDigestPayload;
use App\Modules\Notifications\Domain\RenderedDiscordMessage;
use App\Modules\Notifications\Domain\RenderedMatchPayload;
use App\Modules\Notifications\Domain\RenderedReminderSection;
use App\Modules\Notifications\Domain\RenderedSourceHealthPayload;
use App\Modules\Notifications\Domain\RenderedSourceLink;
use App\Modules\Notifications\Domain\RenderedTestPayload;

/**
 * Maps a persisted outbox payload onto the strict domain renderer and gateway NotificationMessage contract.
 * Only known public vacancy/digest/health fields are read; private notes and secrets are never mapped.
 */
final readonly class OutboxMessageBuilder
{
    public function __construct(private DiscordMessageRenderer $renderer) {}

    public function build(OutboxItemRecord $item): NotificationMessage
    {
        $payload = $item->payload;

        $rendered = match ($item->eventType) {
            NotificationEventType::NewMatch, NotificationEventType::MaterialChange => $this->renderMatch($item, $payload),
            NotificationEventType::HourlyBatch, NotificationEventType::DailyDigest => $this->renderDigest($item->idempotencyKey, $payload),
            NotificationEventType::SourceHealth => $this->renderSourceHealth($item->idempotencyKey, $payload),
            NotificationEventType::SearchReminder => $this->renderReminder($item->idempotencyKey, $payload),
            NotificationEventType::Test => $this->renderTest($item->idempotencyKey, $payload),
        };

        return $this->toNotificationMessage($rendered);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderMatch(OutboxItemRecord $item, array $payload): RenderedDiscordMessage
    {
        return $this->renderer->renderMatch($item->idempotencyKey, new RenderedMatchPayload(
            score: $this->intValue($payload, 'score'),
            presetName: $this->stringValue($payload, 'preset_name', 'Preset'),
            title: $this->stringValue($payload, 'title', 'Untitled role'),
            employer: $this->stringValue($payload, 'employer', 'Unknown employer'),
            workMode: $this->stringValue($payload, 'work_mode', 'Work mode unknown'),
            location: $this->stringValue($payload, 'location', 'Location unknown'),
            salaryContext: $this->stringValue($payload, 'salary_context', 'Salary not disclosed'),
            seniority: $this->stringValue($payload, 'seniority', 'Seniority unknown'),
            reasons: $this->stringList($payload, 'reasons'),
            changedSummary: $this->stringValue($payload, 'changed_summary'),
            aiSummary: $this->nullableString($payload, 'ai_summary'),
            sourceLinks: $this->sourceLinks($payload['source_links'] ?? []),
            appClusterUrl: $this->stringValue($payload, 'app_cluster_url', 'http://localhost'),
            isUpdate: $item->eventType === NotificationEventType::MaterialChange,
            detectedAtIso: $item->createdAt->format('c'),
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderDigest(string $idempotencyKey, array $payload): RenderedDiscordMessage
    {
        $items = [];
        $rawItems = $payload['items'] ?? [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $rawItem) {
                if (! is_array($rawItem)) {
                    continue;
                }

                $items[] = new RenderedDigestItem(
                    score: $this->intValue($rawItem, 'score'),
                    presetName: $this->stringValue($rawItem, 'preset_name', 'Preset'),
                    title: $this->stringValue($rawItem, 'title', 'Untitled role'),
                    employer: $this->stringValue($rawItem, 'employer', 'Unknown employer'),
                    salaryContext: $this->stringValue($rawItem, 'salary_context', 'Salary not disclosed'),
                    sourceLinks: $this->sourceLinks($rawItem['source_links'] ?? []),
                    appClusterUrl: $this->stringValue($rawItem, 'app_cluster_url', 'http://localhost'),
                );
            }
        }

        return $this->renderer->renderDigest($idempotencyKey, new RenderedDigestPayload(
            title: $this->stringValue($payload, 'title', 'Sift Digest'),
            windowLabel: $this->stringValue($payload, 'window_label', 'recent'),
            items: $items,
            totalCount: $this->intValue($payload, 'total_count', count($items)),
            appFeedUrl: $this->stringValue($payload, 'app_feed_url', 'http://localhost'),
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderSourceHealth(string $idempotencyKey, array $payload): RenderedDiscordMessage
    {
        $sourceCode = $this->stringValue($payload, 'source_code');
        if ($sourceCode === '') {
            throw ChannelConfigurationInvalid::because('Source health payload requires a source_code.');
        }

        return $this->renderer->renderSourceHealth($idempotencyKey, new RenderedSourceHealthPayload(
            sourceCode: $sourceCode,
            sourceName: $this->stringValue($payload, 'source_name', $sourceCode),
            circuitState: $this->stringValue($payload, 'circuit_state', 'open'),
            reason: $this->stringValue($payload, 'reason', 'Sustained source failure'),
            consecutiveFailures: $this->intValue($payload, 'consecutive_failures'),
            cooldownSummary: $this->stringValue($payload, 'cooldown_summary', 'Check Operations panel'),
            appSourceUrl: $this->stringValue($payload, 'app_source_url', 'http://localhost'),
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderReminder(string $idempotencyKey, array $payload): RenderedDiscordMessage
    {
        $sections = [];

        foreach (is_array($payload['sections'] ?? null) ? $payload['sections'] : [] as $section) {
            if (! is_array($section) || ! is_array($section['items'] ?? null)) {
                continue;
            }

            $items = array_values(array_map(fn (array $item): array => [
                'title' => $this->stringValue($item, 'title', 'Untitled role'),
                'company' => $this->stringValue($item, 'company', 'Employer unknown'),
                'when' => $this->stringValue($item, 'when'),
                'url' => $this->stringValue($item, 'url'),
            ], array_filter($section['items'], is_array(...))));

            $sections[] = new RenderedReminderSection($this->stringValue($section, 'heading'), $items, $this->intValue($section, 'total', count($items)));
        }

        return $this->renderer->renderReminder(
            $idempotencyKey,
            $this->stringValue($payload, 'title', 'Your job search'),
            $sections,
            $this->stringValue($payload, 'app_url', 'http://localhost'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderTest(string $idempotencyKey, array $payload): RenderedDiscordMessage
    {
        return $this->renderer->renderTest($idempotencyKey, new RenderedTestPayload(
            channelName: $this->stringValue($payload, 'channel_name', 'Discord'),
            sentAtIso: $this->stringValue($payload, 'sent_at_iso'),
            appNotificationsUrl: $this->stringValue($payload, 'app_notifications_url', 'http://localhost'),
        ));
    }

    private function toNotificationMessage(RenderedDiscordMessage $rendered): NotificationMessage
    {
        $httpsUrl = ($rendered->url !== null && preg_match('#^https://[^\s]+$#', $rendered->url) === 1)
            ? $rendered->url
            : null;

        return new NotificationMessage(
            idempotencyKey: $rendered->idempotencyKey,
            title: $rendered->title,
            lines: $rendered->lines,
            url: $httpsUrl,
            embed: $rendered->embed,
        );
    }

    /**
     * @return list<RenderedSourceLink>
     */
    private function sourceLinks(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $links = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $label = $entry['source_label'] ?? $entry['label'] ?? null;
            $url = $entry['url'] ?? null;

            if (is_string($label) && trim($label) !== '' && is_string($url) && trim($url) !== '') {
                $links[] = new RenderedSourceLink($label, $url);
            }
        }

        return $links;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function stringValue(array $payload, string $key, string $default = ''): string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function nullableString(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function intValue(array $payload, string $key, int $default = 0): int
    {
        $value = $payload[$key] ?? null;

        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : $default);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return list<string>
     */
    private function stringList(array $payload, string $key): array
    {
        $value = $payload[$key] ?? null;
        if (! is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $result[] = $item;
            }
        }

        return $result;
    }
}
