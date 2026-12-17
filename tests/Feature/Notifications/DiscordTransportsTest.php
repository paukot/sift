<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\NewNotificationChannel;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\DiscordMessageRenderer;
use App\Modules\Notifications\Domain\RenderedMatchPayload;
use App\Modules\Notifications\Domain\RenderedSourceLink;
use App\Modules\Notifications\Infrastructure\Discord\DiscordChannelTransportRouter;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use Database\Seeders\AdminSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DiscordTransportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_transport_sends_mentions_disabled_and_redacts_secret_on_429(): void
    {
        $this->seed(AdminSeeder::class);
        $user = User::query()->sole();
        config()->set('sift.fakes.discord', false);

        $webhookUrl = 'https://discord.com/api/webhooks/123456789012345678/verySecretWebhookToken123';
        $channels = app(NotificationChannelRepository::class);
        $channel = $channels->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: (string) $user->getKey(),
            type: ChannelType::DiscordWebhook,
            name: 'Webhook',
            plainSecret: $webhookUrl,
            verifiedAt: new DateTimeImmutable('2026-12-16T01:00:00Z'),
        ));

        $attempt = 0;
        $capturedPayload = null;
        Http::fake([
            'https://discord.com/api/webhooks/*' => function (Request $request) use (&$attempt, &$capturedPayload) {
                $attempt++;
                if ($attempt === 1) {
                    return Http::response(['message' => 'Too Many Requests'], 429, ['Retry-After' => '42']);
                }

                $capturedPayload = $request->data();

                return Http::response(['id' => 'wh-msg-777'], 200);
            },
        ]);

        $transport = app(ChannelDeliveryTransport::class);
        $this->assertInstanceOf(DiscordChannelTransportRouter::class, $transport);

        $message = new NotificationMessage('key-1', '[90/100] Senior PHP', ['Remote Poland'], 'https://sift.test/clusters/1');

        try {
            $transport->deliver($channel, $message);
            $this->fail('Expected rate-limit failure on first call.');
        } catch (ChannelDeliveryFailed $failure) {
            $this->assertTrue($failure->retryable);
            $this->assertSame(DeliveryErrorCode::RateLimited, $failure->errorCode);
            $this->assertSame(42, $failure->retryAfterSeconds);
            $this->assertStringNotContainsString('verySecretWebhookToken123', $failure->getMessage());
        }

        $result = $transport->deliver($channel, $message);
        $this->assertSame('wh-msg-777', $result->receipt->messageId);
        $this->assertIsArray($capturedPayload);
        $this->assertSame(['parse' => []], $capturedPayload['allowed_mentions']);
        $this->assertStringContainsString('[90/100] Senior PHP', (string) $capturedPayload['content']);
    }

    public function test_bot_dm_transport_opens_dm_channel_persists_id_and_classifies_50007_as_permanent(): void
    {
        $this->seed(AdminSeeder::class);
        $user = User::query()->sole();
        config()->set('sift.fakes.discord', false);
        config()->set('sift.discord.bot_token', 'BotSecretTokenValue987654');

        $channels = app(NotificationChannelRepository::class);
        $channel = $channels->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: (string) $user->getKey(),
            type: ChannelType::DiscordDm,
            name: 'Admin DM',
            discordUserId: '555666777888999000',
            verifiedAt: new DateTimeImmutable('2026-12-16T01:00:00Z'),
        ));

        $call = 0;
        Http::fake([
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'dm-chan-42'], 200),
            'https://discord.com/api/v10/channels/dm-chan-42/messages' => function () use (&$call) {
                $call++;
                if ($call === 1) {
                    return Http::response(['id' => 'dm-msg-1'], 200);
                }

                return Http::response(['code' => 50007, 'message' => 'Cannot send messages to this user'], 403);
            },
        ]);

        $transport = app(ChannelDeliveryTransport::class);
        $result = $transport->deliver($channel, new NotificationMessage('dm-1', 'Hello', ['Body']));

        $this->assertSame('dm-msg-1', $result->receipt->messageId);
        $updated = $channels->find($channel->id);
        $this->assertNotNull($updated);
        $this->assertSame('dm-chan-42', $updated->discordDmChannelId);

        try {
            $transport->deliver($updated, new NotificationMessage('dm-2', 'Second', ['Body']));
            $this->fail('Expected permanent DM failure on 50007.');
        } catch (ChannelDeliveryFailed $failure) {
            $this->assertFalse($failure->retryable);
            $this->assertSame(DeliveryErrorCode::DmForbidden, $failure->errorCode);
            $this->assertStringNotContainsString('BotSecretTokenValue987654', $failure->getMessage());
        }
    }

    public function test_dm_transport_posts_a_match_as_an_embed_without_plain_content(): void
    {
        $this->seed(AdminSeeder::class);
        $user = User::query()->sole();
        config()->set('sift.fakes.discord', false);
        config()->set('sift.discord.bot_token', 'BotSecretTokenValue987654');

        $channels = app(NotificationChannelRepository::class);
        $channel = $channels->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: (string) $user->getKey(),
            type: ChannelType::DiscordDm,
            name: 'Admin DM',
            discordUserId: '555666777888999000',
            verifiedAt: new DateTimeImmutable('2026-12-16T01:00:00Z'),
        ));

        $captured = null;
        Http::fake([
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'dm-chan-42'], 200),
            'https://discord.com/api/v10/channels/dm-chan-42/messages' => function (Request $request) use (&$captured) {
                $captured = $request->data();

                return Http::response(['id' => 'dm-msg-1'], 200);
            },
        ]);

        $rendered = (new DiscordMessageRenderer)->renderMatch('dm-embed-1', new RenderedMatchPayload(
            score: 91,
            presetName: 'PHP/Laravel',
            title: 'Senior PHP Developer',
            employer: 'Acme',
            workMode: 'Remote',
            location: 'Warsaw',
            salaryContext: 'B2B 25k PLN',
            seniority: 'Senior',
            reasons: ['Laravel required'],
            changedSummary: 'New',
            aiSummary: null,
            sourceLinks: [new RenderedSourceLink('No Fluff Jobs', 'https://nofluffjobs.com/pl/job/1')],
            appClusterUrl: 'https://sift.test/clusters/c-1',
        ));

        app(ChannelDeliveryTransport::class)->deliver($channel, new NotificationMessage(
            idempotencyKey: $rendered->idempotencyKey,
            title: $rendered->title,
            lines: $rendered->lines,
            url: $rendered->url,
            embed: $rendered->embed,
        ));

        $this->assertIsArray($captured);
        $this->assertArrayNotHasKey('content', $captured);
        $this->assertSame(['parse' => []], $captured['allowed_mentions']);
        $this->assertCount(1, $captured['embeds']);

        $embed = $captured['embeds'][0];
        $this->assertSame('Senior PHP Developer', $embed['title']);
        $this->assertSame('https://nofluffjobs.com/pl/job/1', $embed['url']);
        $this->assertSame(['name' => 'Acme'], $embed['author']);
        $this->assertSame(0x2ECC71, $embed['color']);
        $this->assertContains('Score', array_column($embed['fields'], 'name'));
    }

    public function test_fake_channel_transport_is_used_when_fakes_enabled(): void
    {
        $this->assertTrue(config('sift.fakes.discord'));
        $this->assertInstanceOf(FakeChannelDeliveryTransport::class, app(ChannelDeliveryTransport::class));
    }
}
