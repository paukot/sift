<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\NewNotificationChannel;
use App\Modules\Notifications\Domain\ChannelType;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TestAllChannelsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sift.fakes.discord' => false]);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_sends_nothing_and_says_so_while_test_mode_is_on(): void
    {
        config(['sift.fakes.discord' => true]);
        $this->webhook($this->admin, 'Alerts', 'first');

        $this->actingAs($this->admin)
            ->from(route('settings.index'))
            ->post(route('settings.discord.test'))
            ->assertRedirect(route('settings.index'))
            ->assertSessionHas('error', 'Test mode is on, so nothing was sent to Discord. Turn it off, save, and try again.');

        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_asks_for_a_channel_when_there_is_none(): void
    {
        $this->actingAs($this->admin)
            ->post(route('settings.discord.test'))
            ->assertSessionHas('error', 'No channel to test. Add and verify a Discord channel on the Notifications page.');
    }

    public function test_sends_to_every_usable_channel_of_the_signed_in_user_only(): void
    {
        Http::fake(['https://discord.com/api/webhooks/*' => Http::response(['id' => 'message-1'])]);
        $this->webhook($this->admin, 'Alerts', 'first');
        $this->webhook($this->admin, 'Backup', 'second');
        $this->webhook($this->admin, 'Muted', 'muted', enabled: false);
        $this->webhook($this->admin, 'New', 'unverified', verified: false);
        $this->webhook(User::factory()->create(), 'Member channel', 'member');

        $this->actingAs($this->admin)
            ->post(route('settings.discord.test'))
            ->assertSessionHas('success', 'Test message sent to Alerts, Backup. Skipped: Muted (disabled), New (not verified).');

        Http::assertSentCount(2);
    }

    public function test_reports_why_a_channel_failed_next_to_the_ones_that_worked(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/*/working-*' => Http::response(['id' => 'message-1']),
            'https://discord.com/api/webhooks/*/gone-*' => Http::response(['code' => 10015], 404),
        ]);
        $this->webhook($this->admin, 'Alerts', 'working');
        $this->webhook($this->admin, 'Old', 'gone');

        $this->actingAs($this->admin)
            ->post(route('settings.discord.test'))
            ->assertSessionHas('error', 'Test message sent to Alerts. Old failed: Discord webhook or channel was not found.');
    }

    private function webhook(User $user, string $name, string $token, bool $enabled = true, bool $verified = true): void
    {
        app(NotificationChannelRepository::class)->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: (string) $user->getKey(),
            type: ChannelType::DiscordWebhook,
            name: $name,
            plainSecret: "https://discord.com/api/webhooks/123456789012345678/{$token}-webhook-token",
            verifiedAt: $verified ? new DateTimeImmutable('2026-12-16T01:00:00Z') : null,
            enabled: $enabled,
        ));
    }
}
