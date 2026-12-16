<?php

namespace Tests\Feature\Notifications;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Infrastructure\Discord\DiscordErrorClassifier;
use App\Modules\Notifications\Infrastructure\Discord\DiscordHttpClient;
use App\Modules\Notifications\Infrastructure\Discord\DiscordPayloadFormatter;
use App\Modules\Notifications\Infrastructure\Discord\DiscordWebhookGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contracts\NotificationGatewayContractTest;

final class DiscordWebhookGatewayContractTest extends NotificationGatewayContractTest
{
    private const WEBHOOK_URL = 'https://discord.com/api/webhooks/123456789012345678/testWebhookSecretTokenValue';

    private ?DiscordWebhookGateway $instance = null;

    private bool $shouldFailNext = false;

    private bool $nextRetryable = true;

    private ?int $nextRetryAfter = null;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://discord.com/api/webhooks/*' => function (Request $request) {
                if ($this->shouldFailNext) {
                    $this->shouldFailNext = false;

                    if ($this->nextRetryable) {
                        return Http::response(
                            ['message' => 'You are being rate limited.', 'retry_after' => $this->nextRetryAfter ?? 15],
                            429,
                            $this->nextRetryAfter !== null ? ['Retry-After' => (string) $this->nextRetryAfter] : [],
                        );
                    }

                    return Http::response(['code' => 10015, 'message' => 'Unknown Webhook'], 404);
                }

                $this->sequence++;

                return Http::response(['id' => 'wh-msg-'.$this->sequence], 200);
            },
        ]);
    }

    protected function gateway(): NotificationGateway
    {
        return $this->instance ??= new DiscordWebhookGateway(
            self::WEBHOOK_URL,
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
