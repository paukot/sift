<?php

namespace App\Modules\Ingestion\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The unit of work a run belongs to, and with it the run's idempotency key
 * `source:{code}:{slot}`. A scheduled slot is the UTC minute bucket of the
 * scheduler tick, so one source gets at most one scheduled run per minute no
 * matter how often the tick or the job is delivered. A manual slot is unique
 * per invocation. A forced slot is a manual one the owner asked for from the
 * dashboard: it may run outside the polling window, and because the slot is
 * part of the stored run, its detail fetches may too.
 */
final readonly class RunSlot
{
    private function __construct(public string $value) {}

    public static function scheduled(DateTimeInterface $at): self
    {
        $utc = DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'));

        return new self('scheduled:'.$utc->format('Y-m-d\TH:i'));
    }

    public static function manual(string $token): self
    {
        return new self('manual:'.self::token($token));
    }

    public static function forced(string $token): self
    {
        return new self('forced:'.self::token($token));
    }

    /**
     * Rebuild a slot from its serialized value, for example from a job payload.
     */
    public static function fromValue(string $value): self
    {
        if (preg_match('/^(scheduled:\d{4}-\d{2}-\d{2}T\d{2}:\d{2}|(manual|forced):[A-Za-z0-9-]{8,64})$/', $value) !== 1) {
            throw new InvalidArgumentException('Not a valid run slot.');
        }

        return new self($value);
    }

    public function trigger(): RunTrigger
    {
        return str_starts_with($this->value, 'scheduled:') ? RunTrigger::Scheduled : RunTrigger::Manual;
    }

    public function ignoresPollingWindow(): bool
    {
        return str_starts_with($this->value, 'forced:');
    }

    public function idempotencyKey(string $sourceCode): string
    {
        return 'source:'.$sourceCode.':'.$this->value;
    }

    private static function token(string $token): string
    {
        if (preg_match('/^[A-Za-z0-9-]{8,64}$/', $token) !== 1) {
            throw new InvalidArgumentException('A manual slot token is 8 to 64 letters, digits or dashes.');
        }

        return $token;
    }
}
