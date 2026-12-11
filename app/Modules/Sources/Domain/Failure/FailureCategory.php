<?php

namespace App\Modules\Sources\Domain\Failure;

/**
 * Failure classes of docs/04, section 9, with their retry stance.
 */
enum FailureCategory: string
{
    case RetryableTransport = 'retryable_transport';
    case RateLimited = 'rate_limited';
    case PolicyBlocked = 'policy_blocked';
    case AccessBlocked = 'access_blocked';
    case ParseChanged = 'parse_changed';
    case InvalidDomainData = 'invalid_domain_data';
    case DuplicateJobExecution = 'duplicate_job_execution';
    case AiUnavailable = 'ai_unavailable';
    case DiscordUnavailable = 'discord_unavailable';

    /**
     * Whether trying the same work again later can succeed without a human or
     * a policy change. A duplicate execution is an idempotent no-op instead.
     */
    public function isRetryable(): bool
    {
        return match ($this) {
            self::RetryableTransport, self::RateLimited, self::AiUnavailable, self::DiscordUnavailable => true,
            self::PolicyBlocked, self::AccessBlocked, self::ParseChanged, self::InvalidDomainData, self::DuplicateJobExecution => false,
        };
    }

    /**
     * Access blocks and policy blocks stop the source run (docs/02, section 8).
     */
    public function stopsSourceRun(): bool
    {
        return $this === self::AccessBlocked || $this === self::PolicyBlocked;
    }
}
