<?php

namespace Tests\Feature\Notifications;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Infrastructure\Discord\DiscordBotDmGateway;
use App\Modules\Notifications\Infrastructure\Discord\DiscordErrorClassifier;
use App\Modules\Notifications\Infrastructure\Discord\DiscordHttpClient;
use App\Modules\Notifications\Infrastructure\Discord\DiscordPayloadFormatter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contracts\NotificationGatewayContractTest;

final class DiscordBotDmGatewayContractTest extends NotificationGatewayContractTest
{
    private const BOT_TOKEN = 'test-discord-bot-token-secret';

    private ?DiscordBotDmGateway $instance = null;

    private bool $shouldFailNext = false;

    private bool $nextRetryable = true;

    private ?int $nextRetryAfter = null;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'dm-chan-9001'], 200),
            'https://discord.com/api/v10/channels/dm-chan-9001/messages' => function (Request $request) {
                if ($this->shouldFailNext) {
                    $this->shouldFailNext = false;

                    if ($this->nextRetryable) {
                        return Http::response(
                            ['message' => 'Rate limited', 'retry_after' => $this->nextRetryAfter ?? 10],
                            429,
                            $this->nextRetryAfter !== null ? ['Retry-After' => (string) $this->nextRetryAfter] : [],
                        );
                    }

                    return Http::response(['code' => 50007, 'message' => 'Cannot send messages to this user'], 403);
                }

                $this->sequence++;

                return Http::response(['id' => 'dm-msg-'.$this->sequence], 200);
            },
        ]);
    }

    protected function gateway(): NotificationGateway
    {
        return $this->instance ??= new DiscordBotDmGateway(
            self::BOT_TOKEN,
            '987654321098765432',
            new DiscordHttpClient,
            new DiscordPayloadFormatter,
            new DiscordErrorClassifier,
        );
    }

    protected function makeNextSendFail(bool $retryable, ?int $retryAfterSeconds = null): void
    {
        $this->shouldFailNext = true;
        $this->nextRetryable = $retryable;
        $this->nextRetryAfter = $retryAfterSeconds;
    }
}
