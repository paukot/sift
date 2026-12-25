<?php

namespace Tests\Unit\Notifications;

use App\Modules\Notifications\Application\Data\OutboxItemRecord;
use App\Modules\Notifications\Application\OutboxMessageBuilder;
use App\Modules\Notifications\Domain\DiscordMarkdown;
use App\Modules\Notifications\Domain\DiscordMessageRenderer;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Domain\RenderedDigestItem;
use App\Modules\Notifications\Domain\RenderedDigestPayload;
use App\Modules\Notifications\Domain\RenderedMatchPayload;
use App\Modules\Notifications\Domain\RenderedReminderSection;
use App\Modules\Notifications\Domain\RenderedSourceHealthPayload;
use App\Modules\Notifications\Domain\RenderedSourceLink;
use App\Modules\Notifications\Domain\RenderedTestPayload;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DiscordMessageRendererTest extends TestCase
{
    public function test_escapes_discord_markdown_and_mentions_in_untrusted_text(): void
    {
        $escaped = DiscordMarkdown::escape("@everyone **Urgent** _offer_ `rm -rf` [click](https://evil.test)\n<@12345>");

        $this->assertStringNotContainsString('@everyone', $escaped);
        $this->assertStringNotContainsString('<@12345>', $escaped);
        $this->assertStringNotContainsString("\n", $escaped);
        $this->assertStringContainsString('\\*\\*Urgent\\*\\*', $escaped);
        $this->assertStringContainsString('\\_offer\\_', $escaped);
        $this->assertStringContainsString('\\`rm -rf\\`', $escaped);
    }

    public function test_renders_deterministic_match_with_multiple_sources_before_ai_summary(): void
    {
        $renderer = new DiscordMessageRenderer;
        $payload = new RenderedMatchPayload(
            score: 87,
            presetName: 'PHP/Laravel',
            title: 'Senior PHP *Developer*',
            employer: 'Example @everyone Co',
            workMode: 'Remote',
            location: 'Poland',
            salaryContext: 'B2B 22-27k PLN net + VAT/month (explicit)',
            seniority: 'Senior',
            reasons: ['Laravel + PHP required', 'PostgreSQL preferred', 'salary above floor'],
            changedSummary: 'First seen 6 minutes ago',
            aiSummary: 'Backend API team building fintech tools.',
            sourceLinks: [
                new RenderedSourceLink('No Fluff Jobs', 'https://nofluffjobs.com/pl/job/example-1'),
                new RenderedSourceLink('Just Join IT', 'https://justjoin.it/job-offer/example-2'),
            ],
            appClusterUrl: 'https://sift.tailnet.ts.net/clusters/c-1',
        );

        $first = $renderer->renderMatch('key-1', $payload);
        $second = $renderer->renderMatch('key-1', $payload);

        $this->assertSame($first->toContentString(), $second->toContentString());
        $content = $first->toContentString();

        $this->assertStringStartsWith('[87/100 · PHP/Laravel] Senior PHP \\*Developer\\* — Example @', $first->title);
        $this->assertStringNotContainsString('@everyone', $content);
        $this->assertStringContainsString('B2B 22-27k PLN net + VAT/month (explicit)', $content);
        $this->assertStringContainsString('Sources: [No Fluff Jobs](https://nofluffjobs.com/pl/job/example-1) | [Just Join IT](https://justjoin.it/job-offer/example-2)', $content);
        $this->assertStringContainsString('Open in Sift: https://sift.tailnet.ts.net/clusters/c-1', $content);

        $whyPos = strpos($content, 'Why it matched:');
        $aiPos = strpos($content, 'AI summary (unverified):');
        $this->assertIsInt($whyPos);
        $this->assertIsInt($aiPos);
        $this->assertLessThan($aiPos, $whyPos);
    }

    public function test_truncates_oversized_messages_safely_while_preserving_links(): void
    {
        $renderer = new DiscordMessageRenderer;
        $payload = new RenderedMatchPayload(
            score: 92,
            presetName: 'PHP/Laravel',
            title: str_repeat('LongTitle ', 40),
            employer: str_repeat('Employer ', 20),
            workMode: 'Remote',
            location: 'Poland',
            salaryContext: 'B2B 25k PLN',
            seniority: 'Senior',
            reasons: [str_repeat('VeryDetailedMatchReason ', 50)],
            changedSummary: 'Salary changed',
            aiSummary: str_repeat('Optional AI summary text ', 60),
            sourceLinks: [new RenderedSourceLink('Bulldogjob', 'https://bulldogjob.pl/companies/jobs/123')],
            appClusterUrl: 'https://sift.tailnet.ts.net/clusters/c-2',
        );

        $rendered = $renderer->renderMatch('key-2', $payload);
        $content = $rendered->toContentString();

        $this->assertLessThanOrEqual(DiscordMessageRenderer::MAX_TITLE_LENGTH, mb_strlen($rendered->title));
        $this->assertLessThanOrEqual(DiscordMessageRenderer::MAX_LINES, count($rendered->lines));
        $this->assertLessThan(2000, mb_strlen($content));
        $this->assertStringContainsString('https://bulldogjob.pl/companies/jobs/123', $content);
        $this->assertStringContainsString('Open in Sift: https://sift.tailnet.ts.net/clusters/c-2', $content);
    }

    public function test_renders_a_match_as_an_embed_with_a_clickable_title_and_score_colour(): void
    {
        $renderer = new DiscordMessageRenderer;

        $rendered = $renderer->renderMatch('key-embed', new RenderedMatchPayload(
            score: 87,
            presetName: 'PHP/Laravel',
            title: 'Senior PHP *Developer*',
            employer: 'Example @everyone Co',
            workMode: 'Remote',
            location: 'Poland',
            salaryContext: 'B2B 22-27k PLN net + VAT/month',
            seniority: 'Senior',
            reasons: ['Laravel + PHP required', 'salary above floor'],
            changedSummary: 'Qualifying match detected',
            aiSummary: 'Backend API team.',
            sourceLinks: [
                new RenderedSourceLink('No Fluff Jobs', 'https://nofluffjobs.com/pl/job/example-1'),
                new RenderedSourceLink('Just Join IT', 'https://justjoin.it/job-offer/example-2'),
            ],
            appClusterUrl: 'https://sift.tailnet.ts.net/clusters/c-1',
            detectedAtIso: '2026-12-16T02:00:00+00:00',
        ));

        $embed = $rendered->embed;
        $this->assertNotNull($embed);
        $this->assertSame('Senior PHP \\*Developer\\*', $embed->title);
        $this->assertSame('https://nofluffjobs.com/pl/job/example-1', $embed->url);
        $this->assertSame(0x2ECC71, $embed->color);
        $this->assertSame('New listing · PHP/Laravel', $embed->footer);
        $this->assertSame('2026-12-16T02:00:00+00:00', $embed->timestamp);
        $this->assertStringNotContainsString('@everyone', (string) $embed->authorName);
        $this->assertStringContainsString("• Laravel + PHP required\n• salary above floor", $embed->description);
        $this->assertStringContainsString('Backend API team.', $embed->description);
        $this->assertStringNotContainsString('Qualifying match detected', $embed->description);

        $fields = array_column($embed->fields, 'value', 'name');
        $this->assertSame('**87**/100', $fields['Score']);
        $this->assertSame('B2B 22-27k PLN net + VAT/month', $fields['Salary']);
        $this->assertStringContainsString('[Just Join IT](https://justjoin.it/job-offer/example-2)', $fields['Links']);
        $this->assertStringContainsString('[Open in Sift](https://sift.tailnet.ts.net/clusters/c-1)', $fields['Links']);
    }

    public function test_embed_marks_updates_and_falls_back_to_the_sift_link_without_sources(): void
    {
        $renderer = new DiscordMessageRenderer;

        $rendered = $renderer->renderMatch('key-update', new RenderedMatchPayload(
            score: 40,
            presetName: 'Preset',
            title: 'Role',
            employer: 'Acme',
            workMode: 'Remote',
            location: 'Warsaw',
            salaryContext: 'Salary not disclosed',
            seniority: 'Mid',
            reasons: [],
            changedSummary: 'Salary raised',
            aiSummary: null,
            sourceLinks: [],
            appClusterUrl: 'https://sift.test/clusters/c-9',
            isUpdate: true,
        ));

        $embed = $rendered->embed;
        $this->assertNotNull($embed);
        $this->assertSame('https://sift.test/clusters/c-9', $embed->url);
        $this->assertSame(0x95A5A6, $embed->color);
        $this->assertSame('Updated listing · Preset', $embed->footer);
        $this->assertSame("**Changed**\nSalary raised", $embed->description);
        $this->assertNull($embed->timestamp);
    }

    public function test_embed_stays_inside_discord_limits_for_oversized_listings(): void
    {
        $renderer = new DiscordMessageRenderer;

        $rendered = $renderer->renderMatch('key-big', new RenderedMatchPayload(
            score: 92,
            presetName: str_repeat('P', 300),
            title: str_repeat('LongTitle ', 60),
            employer: str_repeat('Employer ', 60),
            workMode: 'Remote',
            location: str_repeat('Somewhere ', 200),
            salaryContext: str_repeat('Salary ', 400),
            seniority: 'Senior',
            reasons: array_fill(0, 12, str_repeat('VeryDetailedMatchReason ', 40)),
            changedSummary: 'x',
            aiSummary: str_repeat('Optional AI summary text ', 200),
            sourceLinks: array_map(
                static fn (int $n): RenderedSourceLink => new RenderedSourceLink('Board '.$n, 'https://board.example/job/'.str_repeat('a', 200).$n),
                range(1, 12),
            ),
            appClusterUrl: 'https://sift.test/clusters/c-1',
        ));

        $embed = $rendered->embed;
        $this->assertNotNull($embed);

        $total = mb_strlen($embed->title) + mb_strlen($embed->description) + mb_strlen((string) $embed->authorName) + mb_strlen((string) $embed->footer);
        foreach ($embed->fields as $field) {
            $this->assertLessThanOrEqual(256, mb_strlen($field['name']));
            $this->assertLessThanOrEqual(1024, mb_strlen($field['value']));
            $total += mb_strlen($field['name']) + mb_strlen($field['value']);
        }

        $this->assertLessThanOrEqual(256, mb_strlen($embed->title));
        $this->assertLessThanOrEqual(256, mb_strlen((string) $embed->authorName));
        $this->assertLessThanOrEqual(2048, mb_strlen((string) $embed->footer));
        $this->assertLessThanOrEqual(4096, mb_strlen($embed->description));
        $this->assertLessThanOrEqual(25, count($embed->fields));
        $this->assertLessThanOrEqual(6000, $total);
    }

    public function test_non_match_messages_carry_no_embed(): void
    {
        $renderer = new DiscordMessageRenderer;

        $test = $renderer->renderTest('test-1', new RenderedTestPayload(
            channelName: 'Admin DM',
            sentAtIso: '2026-12-16T02:00:00Z',
            appNotificationsUrl: 'https://sift.test/notifications',
        ));

        $this->assertNull($test->embed);
    }

    public function test_renders_digest_source_health_and_test_messages(): void
    {
        $renderer = new DiscordMessageRenderer;

        $digest = $renderer->renderDigest('digest-1', new RenderedDigestPayload(
            title: 'Daily Digest',
            windowLabel: '2026-12-16',
            items: [
                new RenderedDigestItem(
                    score: 88,
                    presetName: 'PHP/Laravel',
                    title: 'Backend Engineer',
                    employer: 'Acme',
                    salaryContext: 'B2B 20k PLN',
                    sourceLinks: [new RenderedSourceLink('The Protocol', 'https://theprotocol.it/szczegoly/praca/x')],
                    appClusterUrl: 'https://sift.test/clusters/c-1',
                ),
            ],
            totalCount: 3,
            appFeedUrl: 'https://sift.test/feed',
        ));
        $this->assertStringContainsString('3 matching vacancies', $digest->title);
        $this->assertStringContainsString('…and 2 more matching vacancies in the feed.', $digest->toContentString());

        $health = $renderer->renderSourceHealth('health-1', new RenderedSourceHealthPayload(
            sourceCode: 'pracuj_pl',
            sourceName: 'Pracuj.pl',
            circuitState: 'open',
            reason: 'Consecutive access blocks (HTTP 403)',
            consecutiveFailures: 3,
            cooldownSummary: 'Cooldown 900s until automatic probe',
            appSourceUrl: 'https://sift.test/operations/sources/pracuj_pl',
        ));
        $this->assertStringContainsString('[Source Health · OPEN] Pracuj.pl (pracuj_pl)', $health->title);
        $this->assertStringContainsString('Consecutive failures: 3', $health->toContentString());

        $test = $renderer->renderTest('test-1', new RenderedTestPayload(
            channelName: 'Private Webhook',
            sentAtIso: '2026-12-16T02:00:00Z',
            appNotificationsUrl: 'https://sift.test/notifications',
        ));
        $this->assertStringContainsString('[Sift Test] Delivery verified for Private Webhook', $test->title);
    }

    public function test_a_reminder_names_the_first_items_counts_the_rest_and_stays_inside_discord_limits(): void
    {
        $item = static fn (int $number): array => [
            'title' => "**{$number}** @everyone ".str_repeat('Developer ', 40),
            'company' => str_repeat('Company ', 40),
            'when' => 'due 12 Dec',
            'url' => 'https://sift.example.test/clusters/01a2abb9-9243-71fb-94dd-c71272cc2abb',
        ];

        $message = (new DiscordMessageRenderer)->renderReminder('key', 'Your job search, 12 Dec', [
            new RenderedReminderSection('Follow up', array_map($item, [1, 2, 3, 4]), 9),
        ], 'https://sift.example.test');

        $this->assertNotNull($message->embed);
        $field = $message->embed->fields[0];
        $this->assertSame('Follow up (9)', $field['name']);
        $this->assertStringEndsWith('…and 5 more', $field['value']);
        $this->assertLessThanOrEqual(1024, mb_strlen($field['value']));
        $this->assertSame(4, substr_count($field['value'], '](https://sift.example.test/clusters/'));
        $this->assertStringNotContainsString('@everyone', $field['value']);
    }

    public function test_outbox_message_builder_ignores_private_notes_and_handles_http_app_url(): void
    {
        $builder = new OutboxMessageBuilder(new DiscordMessageRenderer);
        $now = new DateTimeImmutable('2026-12-16T02:00:00Z');

        $item = new OutboxItemRecord(
            id: 'out-1',
            userId: 'user-1',
            channelId: 'ch-1',
            ruleId: 'rule-1',
            clusterId: 'cl-1',
            presetVersionId: 'pv-1',
            sourceCode: null,
            eventType: NotificationEventType::NewMatch,
            eventVersion: '1',
            idempotencyKey: 'u:user-1:ch:ch-1:cl:cl-1:pv:pv-1:new_match:1',
            status: OutboxStatus::Pending,
            payload: [
                'score' => 84,
                'preset_name' => 'PHP/Laravel',
                'title' => 'PHP Engineer',
                'employer' => 'Acme',
                'work_mode' => 'Remote',
                'location' => 'Warsaw',
                'salary_context' => 'B2B 20k PLN',
                'seniority' => 'Senior',
                'reasons' => ['PHP + Laravel matched'],
                'changed_summary' => 'New match',
                'source_links' => [['source_label' => 'No Fluff Jobs', 'url' => 'https://nofluffjobs.com/pl/job/1']],
                'app_cluster_url' => 'http://sift.test/clusters/cl-1',
                'private_notes' => 'DO NOT LEAK MY PERSONAL NOTE',
                'notes' => 'CONFIDENTIAL SALARY EXPECTATION',
            ],
            attempts: 0,
            notBefore: null,
            sentAt: null,
            providerMessageId: null,
            lastErrorCode: null,
            lastErrorMessage: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $message = $builder->build($item);
        $joined = $message->title."\n".implode("\n", $message->lines);

        $this->assertNull($message->url);
        $this->assertStringContainsString('Open in Sift: http://sift.test/clusters/cl-1', $joined);
        $this->assertStringNotContainsString('DO NOT LEAK', $joined);
        $this->assertStringNotContainsString('CONFIDENTIAL SALARY', $joined);
    }
}
