<?php

namespace Tests\Feature\Notifications;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\NotificationGatewayNotConfigured;
use App\Modules\Notifications\Infrastructure\Fake\FakeDiscordGateway;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Contracts\NotificationGatewayContractTest;

class FakeDiscordGatewayTest extends NotificationGatewayContractTest
{
    protected function gateway(): NotificationGateway
    {
        return $this->app->make(NotificationGateway::class);
    }

    protected function makeNextSendFail(bool $retryable, ?int $retryAfterSeconds = null): void
    {
        $this->app->make(FakeDiscordGateway::class)->failNextSends(1, $retryable, $retryAfterSeconds);
    }

    public function test_the_fake_is_bound_by_default_in_the_testing_environment(): void
    {
        $this->assertTrue(config('sift.fakes.discord'));
        $this->assertInstanceOf(FakeDiscordGateway::class, $this->app->make(NotificationGateway::class));
        $this->assertSame($this->app->make(NotificationGateway::class), $this->app->make(NotificationGateway::class));
    }

    public function test_messages_are_kept_in_memory_once_per_key_in_order(): void
    {
        $fake = $this->app->make(FakeDiscordGateway::class);

        $fake->send(new NotificationMessage('event-1', 'First'));
        $fake->send(new NotificationMessage('event-2', 'Second'));
        $fake->send(new NotificationMessage('event-1', 'First again'));

        $this->assertSame(['First', 'Second'], array_map(fn (NotificationMessage $message): string => $message->title, $fake->delivered()));
    }

    public function test_it_makes_no_http_request(): void
    {
        Http::fake();

        $this->gateway()->send(new NotificationMessage('event-1', 'Title'));

        Http::assertNothingSent();
    }

    public function test_resolving_the_gateway_with_the_fake_disabled_fails_clearly(): void
    {
        config(['sift.fakes.discord' => false]);

        $this->expectException(NotificationGatewayNotConfigured::class);
        $this->expectExceptionMessage('SIFT_FAKE_DISCORD');

        $this->app->make(NotificationGateway::class);
    }

    public function test_invalid_messages_are_rejected(): void
    {
        foreach ([
            fn () => new NotificationMessage('bad key with spaces', 'Title'),
            fn () => new NotificationMessage('', 'Title'),
            fn () => new NotificationMessage('key', '   '),
            fn () => new NotificationMessage('key', str_repeat('t', NotificationMessage::MAX_TITLE_LENGTH + 1)),
            fn () => new NotificationMessage('key', 'Title', array_fill(0, NotificationMessage::MAX_LINES + 1, 'line')),
            fn () => new NotificationMessage('key', 'Title', [str_repeat('l', NotificationMessage::MAX_LINE_LENGTH + 1)]),
            fn () => new NotificationMessage('key', 'Title', [], 'http://insecure.example.test'),
            fn () => new NotificationMessage('key', 'Title', [], 'javascript:alert(1)'),
        ] as $build) {
            try {
                $build();
                $this->fail('The message must be rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
