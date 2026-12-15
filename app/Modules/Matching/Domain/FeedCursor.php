<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * The position after one feed item: the four values the feed orders by. The
 * next page starts strictly after it. It is opaque to clients: a URL-safe
 * base64 string. Times are whole seconds in UTC, the precision the projection
 * stores, so the cursor compares exactly with the stored values.
 */
final readonly class FeedCursor
{
    public function __construct(
        public int $score,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public string $clusterId,
    ) {}

    public function encode(): string
    {
        $json = json_encode([
            's' => $this->score,
            'p' => $this->publishedAt?->getTimestamp(),
            'f' => $this->firstSeenAt->getTimestamp(),
            'c' => $this->clusterId,
        ], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @throws InvalidFeedCursor
     */
    public static function decode(string $cursor): self
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($decoded === false) {
            throw InvalidFeedCursor::malformed();
        }

        try {
            $data = json_decode($decoded, true, 4, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw InvalidFeedCursor::malformed();
        }

        if (! is_array($data)
            || ! is_int($data['s'] ?? null) || $data['s'] < 0 || $data['s'] > 100
            || ! is_int($data['f'] ?? null)
            || ! array_key_exists('p', $data) || ! ($data['p'] === null || is_int($data['p']))
            || ! is_string($data['c'] ?? null) || $data['c'] === '') {
            throw InvalidFeedCursor::malformed();
        }

        $utc = new DateTimeZone('UTC');

        return new self(
            $data['s'],
            $data['p'] === null ? null : (new DateTimeImmutable('@'.$data['p']))->setTimezone($utc),
            (new DateTimeImmutable('@'.$data['f']))->setTimezone($utc),
            $data['c'],
        );
    }
}
