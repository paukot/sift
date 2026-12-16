<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sole outbound HTTP client for the Notifications module (enforcing HTTPS + Discord host allowlist + no redirects).
 */
final class DiscordHttpClient
{
    /** @var list<string> */
    private const ALLOWED_HOSTS = [
        'discord.com',
        'discordapp.com',
        'ptb.discord.com',
        'canary.discord.com',
    ];

    /**
     * @param  array<string, mixed>  $jsonPayload
     * @param  array<string, string>  $headers
     * @param  list<string>  $explicitSecrets
     */
    public function postJson(
        string $url,
        array $jsonPayload,
        array $headers = [],
        int $timeoutSeconds = 10,
        array $explicitSecrets = [],
    ): DiscordHttpResponse {
        $this->assertAllowedDiscordUrl($url, $explicitSecrets);

        try {
            $request = Http::timeout(max(1, $timeoutSeconds))
                ->withoutRedirecting()
                ->acceptJson()
                ->asJson();

            if ($headers !== []) {
                $request = $request->withHeaders($headers);
            }

            $response = $request->post($url, $jsonPayload);
        } catch (ConnectionException $exception) {
            throw new ChannelDeliveryFailed(
                message: 'Network error while connecting to Discord API: '.$exception->getMessage(),
                errorCode: DeliveryErrorCode::NetworkError,
                retryable: true,
                explicitSecrets: $explicitSecrets,
            );
        }

        $decoded = $response->json();

        return new DiscordHttpResponse(
            status: $response->status(),
            successful: $response->successful(),
            body: is_array($decoded) ? $decoded : [],
            retryAfterHeader: $response->header('Retry-After') !== '' ? $response->header('Retry-After') : null,
            rateLimitResetAfterHeader: $response->header('X-RateLimit-Reset-After') !== '' ? $response->header('X-RateLimit-Reset-After') : null,
        );
    }

    /**
     * @param  list<string>  $explicitSecrets
     */
    private function assertAllowedDiscordUrl(string $url, array $explicitSecrets): void
    {
        $parts = parse_url(trim($url));
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        if ($scheme !== 'https' || ! in_array($host, self::ALLOWED_HOSTS, true)) {
            throw new ChannelDeliveryFailed(
                message: 'Outbound Discord request URL must use HTTPS and an allowed Discord API host.',
                errorCode: DeliveryErrorCode::InvalidCredentials,
                retryable: false,
                explicitSecrets: $explicitSecrets,
            );
        }
    }
}
