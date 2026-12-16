<?php

namespace App\Modules\Notifications\Domain;

/**
 * Deterministic Discord message renderer (docs/07, section 8).
 *
 * Produces concise, Markdown-safe notifications within Discord length limits
 * without private workflow state or secret credentials.
 */
final class DiscordMessageRenderer
{
    public const MAX_TITLE_LENGTH = 256;

    public const MAX_LINES = 20;

    public const MAX_LINE_LENGTH = 900;

    public const MAX_TOTAL_CHARS = 1900;

    public function renderMatch(string $idempotencyKey, RenderedMatchPayload $payload): RenderedDiscordMessage
    {
        $title = DiscordMarkdown::truncate(
            sprintf(
                '[%d/100 · %s] %s — %s',
                max(0, min(100, $payload->score)),
                DiscordMarkdown::escape($payload->presetName),
                DiscordMarkdown::escape($payload->title),
                DiscordMarkdown::escape($payload->employer),
            ),
            self::MAX_TITLE_LENGTH,
        );

        $contextParts = array_values(array_filter([
            DiscordMarkdown::escape($payload->workMode),
            DiscordMarkdown::escape($payload->location),
            DiscordMarkdown::escape($payload->salaryContext),
            DiscordMarkdown::escape($payload->seniority),
        ], static fn (string $part): bool => $part !== ''));

        $lines = [];
        if ($contextParts !== []) {
            $lines[] = implode(' · ', $contextParts);
        }

        if ($payload->reasons !== []) {
            $escapedReasons = array_map(
                static fn (string $reason): string => DiscordMarkdown::escape($reason),
                $payload->reasons,
            );
            $lines[] = '';
            $lines[] = 'Why it matched: '.implode('; ', $escapedReasons);
        }

        if (trim($payload->changedSummary) !== '') {
            $lines[] = 'Changed/new: '.DiscordMarkdown::escape($payload->changedSummary);
        }

        if ($payload->aiSummary !== null && trim($payload->aiSummary) !== '') {
            $lines[] = 'AI summary (unverified): '.DiscordMarkdown::escape($payload->aiSummary);
        }

        $footer = $this->sourceAndAppLines($payload->sourceLinks, $payload->appClusterUrl);

        return $this->assembleBounded($idempotencyKey, $title, $lines, $footer, $payload->appClusterUrl);
    }

    public function renderDigest(string $idempotencyKey, RenderedDigestPayload $payload): RenderedDiscordMessage
    {
        $title = DiscordMarkdown::truncate(
            sprintf(
                '[%s] %d matching vacancies (%s)',
                DiscordMarkdown::escape($payload->title),
                max(0, $payload->totalCount),
                DiscordMarkdown::escape($payload->windowLabel),
            ),
            self::MAX_TITLE_LENGTH,
        );

        $lines = [];
        foreach ($payload->items as $index => $item) {
            if (count($lines) >= self::MAX_LINES - 2) {
                break;
            }

            $sources = implode(', ', array_map(
                static fn (RenderedSourceLink $link): string => sprintf(
                    '[%s](%s)',
                    DiscordMarkdown::escape($link->sourceLabel),
                    $link->url,
                ),
                $item->sourceLinks,
            ));

            $summary = sprintf(
                '%d. [%d/100 · %s] %s — %s (%s)',
                $index + 1,
                max(0, min(100, $item->score)),
                DiscordMarkdown::escape($item->presetName),
                DiscordMarkdown::escape($item->title),
                DiscordMarkdown::escape($item->employer),
                DiscordMarkdown::escape($item->salaryContext),
            );

            $suffix = $sources !== '' ? ' · '.$sources : '';
            $lines[] = DiscordMarkdown::truncate($summary.$suffix, self::MAX_LINE_LENGTH);
        }

        if ($payload->totalCount > count($payload->items)) {
            $remaining = $payload->totalCount - count($payload->items);
            $lines[] = sprintf('…and %d more matching vacancies in the feed.', $remaining);
        }

        $footer = [
            'Open in Sift: '.$payload->appFeedUrl,
        ];

        return $this->assembleBounded($idempotencyKey, $title, $lines, $footer, $payload->appFeedUrl);
    }

    public function renderSourceHealth(string $idempotencyKey, RenderedSourceHealthPayload $payload): RenderedDiscordMessage
    {
        $title = DiscordMarkdown::truncate(
            sprintf(
                '[Source Health · %s] %s (%s)',
                DiscordMarkdown::escape(strtoupper($payload->circuitState)),
                DiscordMarkdown::escape($payload->sourceName),
                preg_replace('/[^a-z0-9_.-]/i', '', $payload->sourceCode) ?? $payload->sourceCode,
            ),
            self::MAX_TITLE_LENGTH,
        );

        $lines = [
            'Reason: '.DiscordMarkdown::escape($payload->reason),
            sprintf('Consecutive failures: %d', max(0, $payload->consecutiveFailures)),
            'Cooldown: '.DiscordMarkdown::escape($payload->cooldownSummary),
        ];

        $footer = [
            'Inspect source: '.$payload->appSourceUrl,
        ];

        return $this->assembleBounded($idempotencyKey, $title, $lines, $footer, $payload->appSourceUrl);
    }

    public function renderTest(string $idempotencyKey, RenderedTestPayload $payload): RenderedDiscordMessage
    {
        $title = DiscordMarkdown::truncate(
            sprintf('[Sift Test] Delivery verified for %s', DiscordMarkdown::escape($payload->channelName)),
            self::MAX_TITLE_LENGTH,
        );

        $lines = [
            'This is a diagnostic test notification from Sift.',
            'Sent at: '.DiscordMarkdown::escape($payload->sentAtIso),
            'Notifications settings: '.$payload->appNotificationsUrl,
        ];

        return $this->assembleBounded($idempotencyKey, $title, $lines, [], $payload->appNotificationsUrl);
    }

    /**
     * @param  list<RenderedSourceLink>  $sourceLinks
     * @return list<string>
     */
    private function sourceAndAppLines(array $sourceLinks, string $appClusterUrl): array
    {
        $footer = [];

        if ($sourceLinks !== []) {
            $formatted = array_map(
                static fn (RenderedSourceLink $link): string => sprintf(
                    '[%s](%s)',
                    DiscordMarkdown::escape($link->sourceLabel),
                    $link->url,
                ),
                $sourceLinks,
            );
            $footer[] = 'Sources: '.implode(' | ', $formatted);
        }

        $footer[] = 'Open in Sift: '.$appClusterUrl;

        return $footer;
    }

    /**
     * Keep title and footer links intact while trimming middle body lines to fit Discord's 2000-char limit.
     *
     * @param  list<string>  $bodyLines
     * @param  list<string>  $footerLines
     */
    private function assembleBounded(
        string $idempotencyKey,
        string $title,
        array $bodyLines,
        array $footerLines,
        ?string $url,
    ): RenderedDiscordMessage {
        $normalizedFooter = array_map(
            static fn (string $line): string => DiscordMarkdown::truncate($line, self::MAX_LINE_LENGTH),
            $footerLines,
        );

        $footerCost = array_sum(array_map(static fn (string $line): int => mb_strlen($line) + 1, $normalizedFooter));
        $availableForBody = max(0, self::MAX_TOTAL_CHARS - mb_strlen($title) - $footerCost);
        $maxBodyLines = max(0, self::MAX_LINES - count($normalizedFooter));

        $boundedBody = [];
        $used = 0;

        foreach ($bodyLines as $line) {
            if (count($boundedBody) >= $maxBodyLines) {
                break;
            }

            $cleanLine = DiscordMarkdown::truncate($line, self::MAX_LINE_LENGTH);
            $lineCost = mb_strlen($cleanLine) + 1;

            if ($used + $lineCost > $availableForBody) {
                $remaining = $availableForBody - $used - 1;
                if ($remaining >= 16) {
                    $boundedBody[] = DiscordMarkdown::truncate($cleanLine, $remaining);
                }
                break;
            }

            $boundedBody[] = $cleanLine;
            $used += $lineCost;
        }

        $allLines = array_merge($boundedBody, $normalizedFooter);

        return new RenderedDiscordMessage(
            idempotencyKey: $idempotencyKey,
            title: $title,
            lines: $allLines,
            url: $url,
        );
    }
}
