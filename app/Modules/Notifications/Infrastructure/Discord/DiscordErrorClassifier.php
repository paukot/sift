<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use Illuminate\Http\Client\Response;

/**
 * Maps Discord HTTP and JSON error responses to retryable or permanent ChannelDeliveryFailed exceptions.
 */
final class DiscordErrorClassifier
{
    /**
     * @param  list<string>  $explicitSecrets
     */
    public function fromResponse(Response $response, array $explicitSecrets = []): ChannelDeliveryFailed
    {
        $status = $response->status();
        $decoded = $response->json();
        $body = is_array($decoded) ? $decoded : [];

        $discordCode = isset($body['code']) && is_int($body['code']) ? $body['code'] : null;
        $retryAfter = $this->retryAfterSeconds($response, $body);

        $metadata = array_filter([
            'http_status' => $status,
            'discord_code' => $discordCode,
        ], static fn (mixed $value): bool => $value !== null);

        if ($status === 429) {
            return new ChannelDeliveryFailed(
                message: 'Discord rate limit reached.',
                errorCode: DeliveryErrorCode::RateLimited,
                retryable: true,
                retryAfterSeconds: $retryAfter,
                httpStatus: $status,
                responseMetadata: $metadata,
                explicitSecrets: $explicitSecrets,
            );
        }

        if ($status >= 500) {
            return new ChannelDeliveryFailed(
                message: sprintf('Discord returned HTTP %d.', $status),
                errorCode: DeliveryErrorCode::ServerError,
                retryable: true,
                retryAfterSeconds: $retryAfter,
                httpStatus: $status,
                responseMetadata: $metadata,
                explicitSecrets: $explicitSecrets,
            );
        }

        if ($discordCode === 50007) {
            return new ChannelDeliveryFailed(
                message: 'Discord rejected the direct message (recipient has DMs disabled or shares no server).',
                errorCode: DeliveryErrorCode::DmForbidden,
                retryable: false,
                httpStatus: $status,
                responseMetadata: $metadata,
                explicitSecrets: $explicitSecrets,
            );
        }

        if (in_array($discordCode, [10013, 50001], true)) {
            return new ChannelDeliveryFailed(
                message: 'Discord rejected the target user or DM channel.',
                errorCode: DeliveryErrorCode::InvalidRecipient,
                retryable: false,
                httpStatus: $status,
                responseMetadata: $metadata,
                explicitSecrets: $explicitSecrets,
            );
        }

        if ($discordCode === 10015 || $status === 404) {
            return new ChannelDeliveryFailed(
                message: 'Discord webhook or channel was not found.',
                errorCode: DeliveryErrorCode::WebhookNotFound,
                retryable: false,
                httpStatus: $status,
                responseMetadata: $metadata,
                explicitSecrets: $explicitSecrets,
            );
        }

        if (in_array($status, [401, 403], true)) {
            return new ChannelDeliveryFailed(
                message: sprintf('Discord rejected credentials or permissions (HTTP %d).', $status),
                errorCode: DeliveryErrorCode::InvalidCredentials,
                retryable: false,
                httpStatus: $status,
                responseMetadata: $metadata,
                explicitSecrets: $explicitSecrets,
            );
        }

        return new ChannelDeliveryFailed(
            message: sprintf('Discord rejected the notification request (HTTP %d).', $status),
            errorCode: DeliveryErrorCode::Unknown,
            retryable: false,
            httpStatus: $status,
            responseMetadata: $metadata,
            explicitSecrets: $explicitSecrets,
        );
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private function retryAfterSeconds(Response $response, array $body): ?int
    {
        if (isset($body['retry_after']) && is_numeric($body['retry_after'])) {
            return max(1, (int) ceil((float) $body['retry_after']));
        }

        $header = $response->header('Retry-After');
        if ($header !== '' && is_numeric($header)) {
            return max(1, (int) ceil((float) $header));
        }

        $rateLimitHeader = $response->header('X-RateLimit-Reset-After');
        if ($rateLimitHeader !== '' && is_numeric($rateLimitHeader)) {
            return max(1, (int) ceil((float) $rateLimitHeader));
        }

        return null;
    }
}
