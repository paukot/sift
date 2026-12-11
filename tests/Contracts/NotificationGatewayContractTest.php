<?php

namespace Tests\Contracts;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\DeliveryFailed;
use Tests\TestCase;

/**
 * Behaviour every NotificationGateway must have, fake or real. A real Discord
 * adapter extends this class, builds itself over Http::fake() responses in
 * gateway() and makes makeNextSendFail() queue a rate-limit, outage or
 * rejection response.
 */
abstract class NotificationGatewayContractTest extends TestCase
{
    abstract protected function gateway(): NotificationGateway;

    /**
     * Make the gateway's next send fail. A retry hint is only meaningful for retryable failures.
     */
    abstract protected function makeNextSendFail(bool $retryable, ?int $retryAfterSeconds = null): void;

    private function message(string $key = 'user-1:channel-1:cluster-1:preset-1:new_match:1'): NotificationMessage
    {
        return new NotificationMessage($key, '[87/100 · PHP/Laravel] Senior PHP Developer', ['Remote Poland · B2B'], 'https://sift.test/listings/1');
    }

    public function test_a_delivery_returns_a_receipt(): void
    {
        $receipt = $this->gateway()->send($this->message());

        $this->assertNotSame('', $receipt->messageId);
        $this->assertFalse($receipt->duplicate);
    }

    public function test_the_same_idempotency_key_is_delivered_once(): void
    {
        $gateway = $this->gateway();

        $first = $gateway->send($this->message());
        $second = $gateway->send($this->message());

        $this->assertFalse($first->duplicate);
        $this->assertTrue($second->duplicate);
        $this->assertSame($first->messageId, $second->messageId);
    }

    public function test_different_idempotency_keys_are_different_messages(): void
    {
        $gateway = $this->gateway();

        $first = $gateway->send($this->message('event-1'));
        $second = $gateway->send($this->message('event-2'));

        $this->assertNotSame($first->messageId, $second->messageId);
        $this->assertFalse($second->duplicate);
    }

    public function test_a_retryable_failure_carries_the_retry_hint(): void
    {
        $gateway = $this->gateway();
        $this->makeNextSendFail(retryable: true, retryAfterSeconds: 30);

        try {
            $gateway->send($this->message());
            $this->fail('A failing gateway must raise DeliveryFailed.');
        } catch (DeliveryFailed $failure) {
            $this->assertTrue($failure->retryable);
            $this->assertSame(30, $failure->retryAfterSeconds);
        }
    }

    public function test_a_permanent_failure_is_not_retryable(): void
    {
        $gateway = $this->gateway();
        $this->makeNextSendFail(retryable: false);

        try {
            $gateway->send($this->message());
            $this->fail('A rejecting gateway must raise DeliveryFailed.');
        } catch (DeliveryFailed $failure) {
            $this->assertFalse($failure->retryable);
        }
    }

    public function test_a_failed_send_does_not_consume_the_idempotency_key(): void
    {
        $gateway = $this->gateway();
        $this->makeNextSendFail(retryable: true);

        try {
            $gateway->send($this->message());
        } catch (DeliveryFailed) {
            // Expected: the retry below must still deliver the message.
        }

        $retry = $gateway->send($this->message());

        $this->assertFalse($retry->duplicate, 'A message that was never accepted must be delivered by the retry.');
    }

    public function test_a_failure_message_never_contains_a_secret_url(): void
    {
        $gateway = $this->gateway();
        $this->makeNextSendFail(retryable: true);

        try {
            $gateway->send($this->message());
        } catch (DeliveryFailed $failure) {
            $this->assertStringNotContainsString('webhooks', $failure->getMessage());
            $this->assertStringNotContainsString('Bearer', $failure->getMessage());
        }
    }
}
