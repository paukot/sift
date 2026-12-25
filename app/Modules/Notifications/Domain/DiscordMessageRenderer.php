<?php

namespace App\Modules\Notifications\Domain;

/**
 * Deterministic Discord message renderer (docs/07, section 8).
 *
 * Produces concise, Markdown-safe notifications within Discord length limits
 * without private notes or secret credentials. Only the daily reminder, which the
 * user sets up for that, says where they applied.
 */
final class DiscordMessageRenderer
{
    public const MAX_TITLE_LENGTH = 256;

    public const MAX_LINES = 20;

    public const MAX_LINE_LENGTH = 900;

    public const MAX_TOTAL_CHARS = 1900;

    public const MAX_EMBED_REASONS = 6;

    public const MAX_EMBED_REASON_LENGTH = 200;

    public const MAX_EMBED_SUMMARY_LENGTH = 600;

    public const MAX_EMBED_SOURCES = 6;

    public const MAX_EMBED_FIELD_VALUE_LENGTH = 1000;

    public const MAX_EMBED_FOOTER_LENGTH = 200;

    /** Short enough that four linked reminders fit one embed field whole. */
    public const MAX_REMINDER_TITLE_LENGTH = 70;

    public const MAX_REMINDER_COMPANY_LENGTH = 40;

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

        return $this->assembleBounded($idempotencyKey, $title, $lines, $footer, $payload->appClusterUrl, $this->matchEmbed($payload));
    }

    /**
     * The card a vacancy alert is delivered as: the role as a clickable title, the
     * company above it, a colour that tracks the score, and the facts as fields.
     */
    private function matchEmbed(RenderedMatchPayload $payload): RenderedDiscordEmbed
    {
        $score = max(0, min(100, $payload->score));

        $fields = [
            $this->field('Score', sprintf('**%d**/100', $score), true),
            $this->field('Salary', DiscordMarkdown::escape($payload->salaryContext), true),
            $this->field('Work mode', DiscordMarkdown::escape($payload->workMode), true),
            $this->field('Location', DiscordMarkdown::escape($payload->location), true),
            $this->field('Seniority', DiscordMarkdown::escape($payload->seniority), true),
            $this->field('Preset', DiscordMarkdown::escape($payload->presetName), true),
        ];

        $links = $this->embedLinks($payload);
        if ($links !== '') {
            $fields[] = $this->field('Links', $links, false);
        }

        $kind = $payload->isUpdate ? 'Updated listing' : 'New listing';

        return new RenderedDiscordEmbed(
            title: DiscordMarkdown::truncate(DiscordMarkdown::escape($payload->title), self::MAX_TITLE_LENGTH),
            url: $this->embedUrl($payload),
            description: $this->embedDescription($payload),
            color: self::colorForScore($score),
            authorName: DiscordMarkdown::truncate(DiscordMarkdown::plain($payload->employer), self::MAX_TITLE_LENGTH),
            fields: array_values(array_filter($fields, static fn (array $field): bool => $field['value'] !== '')),
            footer: DiscordMarkdown::truncate($kind.' · '.DiscordMarkdown::plain($payload->presetName), self::MAX_EMBED_FOOTER_LENGTH),
            timestamp: $payload->detectedAtIso,
        );
    }

    private static function colorForScore(int $score): int
    {
        return match (true) {
            $score >= 85 => 0x2ECC71,
            $score >= 70 => 0x3498DB,
            $score >= 50 => 0xF1C40F,
            default => 0x95A5A6,
        };
    }

    private function embedDescription(RenderedMatchPayload $payload): string
    {
        $sections = [];

        $reasons = array_slice($payload->reasons, 0, self::MAX_EMBED_REASONS);
        if ($reasons !== []) {
            $bullets = array_map(
                static fn (string $reason): string => '• '.DiscordMarkdown::truncate(DiscordMarkdown::escape($reason), self::MAX_EMBED_REASON_LENGTH),
                $reasons,
            );
            $sections[] = "**Why it matched**\n".implode("\n", $bullets);
        }

        if ($payload->isUpdate && trim($payload->changedSummary) !== '') {
            $sections[] = '**Changed**'."\n".DiscordMarkdown::truncate(DiscordMarkdown::escape($payload->changedSummary), self::MAX_EMBED_REASON_LENGTH);
        }

        if ($payload->aiSummary !== null && trim($payload->aiSummary) !== '') {
            $sections[] = "**AI summary** (unverified)\n".DiscordMarkdown::truncate(DiscordMarkdown::escape($payload->aiSummary), self::MAX_EMBED_SUMMARY_LENGTH);
        }

        return implode("\n\n", $sections);
    }

    private function embedLinks(RenderedMatchPayload $payload): string
    {
        $links = [];

        foreach (array_slice($payload->sourceLinks, 0, self::MAX_EMBED_SOURCES) as $link) {
            if (self::isWebUrl($link->url)) {
                $links[] = sprintf('[%s](%s)', DiscordMarkdown::escape($link->sourceLabel), $link->url);
            }
        }

        $lines = [];
        if ($links !== []) {
            $lines[] = implode(' · ', $links);
        }

        if (self::isWebUrl($payload->appClusterUrl)) {
            $lines[] = sprintf('[Open in Sift](%s)', $payload->appClusterUrl);
        }

        return DiscordMarkdown::truncate(implode("\n", $lines), self::MAX_EMBED_FIELD_VALUE_LENGTH);
    }

    /**
     * The title links to the first source's ad, falling back to the vacancy in Sift.
     */
    private function embedUrl(RenderedMatchPayload $payload): ?string
    {
        foreach ($payload->sourceLinks as $link) {
            if (self::isWebUrl($link->url)) {
                return $link->url;
            }
        }

        return self::isWebUrl($payload->appClusterUrl) ? $payload->appClusterUrl : null;
    }

    private static function isWebUrl(string $url): bool
    {
        return preg_match('#^https?://[^\s]+$#', $url) === 1;
    }

    /**
     * @return array{name: string, value: string, inline: bool}
     */
    private function field(string $name, string $value, bool $inline): array
    {
        return [
            'name' => $name,
            'value' => DiscordMarkdown::truncate($value, self::MAX_EMBED_FIELD_VALUE_LENGTH),
            'inline' => $inline,
        ];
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

    /**
     * The daily reminder: one field for each group, each item linked to the app.
     *
     * @param  list<RenderedReminderSection>  $sections
     */
    public function renderReminder(string $idempotencyKey, string $title, array $sections, string $appUrl): RenderedDiscordMessage
    {
        $title = DiscordMarkdown::truncate(DiscordMarkdown::escape($title), self::MAX_TITLE_LENGTH);
        $lines = [];
        $fields = [];

        foreach ($sections as $section) {
            $heading = sprintf('%s (%d)', DiscordMarkdown::escape($section->heading), max(0, $section->total));
            $lines[] = $heading;
            $entries = [];

            foreach ($section->items as $item) {
                $name = DiscordMarkdown::truncate(DiscordMarkdown::escape($item['title']), self::MAX_REMINDER_TITLE_LENGTH);
                $rest = sprintf(
                    ' · %s, %s',
                    DiscordMarkdown::truncate(DiscordMarkdown::escape($item['company']), self::MAX_REMINDER_COMPANY_LENGTH),
                    DiscordMarkdown::escape($item['when']),
                );
                $lines[] = '• '.$name.$rest;
                $entries[] = '• '.(self::isWebUrl($item['url']) ? sprintf('[%s](%s)', $name, $item['url']) : $name).$rest;
            }

            if ($section->total > count($section->items)) {
                $more = sprintf('…and %d more', $section->total - count($section->items));
                $lines[] = $more;
                $entries[] = $more;
            }

            $fields[] = $this->field($heading, implode("\n", $entries), false);
        }

        $embed = new RenderedDiscordEmbed(
            title: $title,
            url: self::isWebUrl($appUrl) ? $appUrl : null,
            description: '',
            color: 0x3498DB,
            authorName: null,
            fields: $fields,
            footer: null,
            timestamp: null,
        );

        return $this->assembleBounded($idempotencyKey, $title, $lines, ['Open in Sift: '.$appUrl], $appUrl, $embed);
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
        ?RenderedDiscordEmbed $embed = null,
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
            embed: $embed,
        );
    }
}
