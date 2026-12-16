<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\ChannelCreationResult;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Shared\Clock\Clock;

/**
 * Generates a short-lived verification code and attempts to deliver it via Discord DM.
 */
final readonly class DiscordVerificationDispatcher
{
    public const TTL_MINUTES = 15;

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private NotificationChannelRepository $channels,
        private ChannelDeliveryTransport $transport,
        private Clock $clock,
    ) {}

    public function issueAndSend(NotificationChannelRecord $channel): ChannelCreationResult
    {
        $now = $this->clock->now();
        $code = $this->generateCode();
        $hash = hash('sha256', $code);
        $expiresAt = $now->addMinutes(self::TTL_MINUTES)->toDateTimeImmutable();

        $updated = $this->channels->setVerificationToken($channel->id, $hash, $expiresAt);

        $message = new NotificationMessage(
            idempotencyKey: IdempotencyKey::forTest($updated->userId, $updated->id, 'verify-'.$now->getTimestamp().'-'.substr($hash, 0, 8)),
            title: '[Sift] Verify your Discord DM channel',
            lines: [
                'Enter this verification code in Sift within '.self::TTL_MINUTES.' minutes:',
                'Verification code: '.$code,
            ],
        );

        try {
            $this->transport->deliver($updated, $message);
            $updated = $this->channels->clearFailure($updated->id);

            return new ChannelCreationResult($updated, verificationDelivered: true);
        } catch (ChannelDeliveryFailed $failure) {
            $updated = $this->channels->recordFailure(
                $updated->id,
                $failure->errorCode,
                $failure->getMessage(),
                $this->clock->now()->toDateTimeImmutable(),
            );

            return new ChannelCreationResult(
                channel: $updated,
                verificationDelivered: false,
                verificationError: $failure->getMessage(),
            );
        }
    }

    private function generateCode(): string
    {
        $alphabetLength = strlen(self::ALPHABET);
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= self::ALPHABET[random_int(0, $alphabetLength - 1)];
        }

        return $code;
    }
}
