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
