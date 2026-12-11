<?php

namespace App\Shared\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Stringable;
use Throwable;

/**
 * Monolog processor that keeps secrets and source content out of the logs
 * (docs/09, section 4). It redacts:
 *
 * - values whose key names an authorization header, cookie, token, secret,
 *   webhook, API key or password;
 * - values whose key names a description or a body, because source text must
 *   never be logged;
 * - Discord webhook URLs, bearer tokens and secret-looking query parameters
 *   inside any string, including the message;
 * - exception objects, which are reduced to class, scrubbed message and code.
 */
final class RedactSensitiveData implements ProcessorInterface
{
    public const REDACTED = '[redacted]';

    /** @var list<string> Key segments (split on case changes and non-alphanumerics). */
    private const SENSITIVE_SEGMENTS = [
        'authorization', 'auth', 'cookie', 'cookies', 'token', 'secret', 'webhook', 'password', 'passwd',
        'apikey', 'credential', 'credentials', 'prompt', 'description', 'body',
    ];

    private const MAX_DEPTH = 6;

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->scrubString($record->message),
            context: $this->redactArray($record->context, 0),
            extra: $this->redactArray($record->extra, 0),
        );
    }

    /**
     * Redact an arbitrary context array outside a log record, for example
     * before it is stored as sanitized error context.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public function redactContext(array $values): array
    {
        return $this->redactArray($values, 0);
    }

    /**
     * Remove secrets from one string (webhook URLs, bearer tokens, secret
     * query parameters).
     */
    public function scrub(string $value): string
    {
        return $this->scrubString($value);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function redactArray(array $values, int $depth): array
    {
        $redacted = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $redacted[$key] = self::REDACTED;

                continue;
            }

            $redacted[$key] = $this->redactValue($value, $depth + 1);
        }

        return $redacted;
    }

    private function redactValue(mixed $value, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            return self::REDACTED;
        }

        return match (true) {
            is_string($value) => $this->scrubString($value),
            is_array($value) => $this->redactArray($value, $depth),
            $value instanceof Throwable => [
                'class' => $value::class,
                'message' => $this->scrubString($value->getMessage()),
                'code' => $value->getCode(),
            ],
            is_object($value) && ! $value instanceof Stringable => $value::class,
            $value instanceof Stringable => $this->scrubString((string) $value),
            default => $value,
        };
    }

    private function isSensitiveKey(string $key): bool
    {
        $spaced = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key);
        $segments = preg_split('/[^a-z0-9]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY);

        if ($segments === false) {
            return true;
        }

        if (array_intersect($segments, self::SENSITIVE_SEGMENTS) !== []) {
            return true;
        }

        return str_contains(implode('_', $segments), 'api_key');
    }

    private function scrubString(string $value): string
    {
        $patterns = [
            '#https?://[a-z0-9.\-]*discord(?:app)?\.com/api(?:/v\d+)?/webhooks/\S+#i' => 'https://discord.com/api/webhooks/'.self::REDACTED,
            '/\bBearer\s+[A-Za-z0-9._~+\/=-]+/i' => 'Bearer '.self::REDACTED,
            '/\b(token|api[_-]?key|apikey|password|passwd|secret|webhook)=([^&\s"\']+)/i' => '$1='.self::REDACTED,
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $value);
    }
}
