<?php

namespace App\Modules\Sources\Domain;

/**
 * Why the policy gate refused a request. UNSAFE_URL is added to the documented
 * list so a URL rejected by the shared URL guard is also a typed policy denial.
 */
enum DenialReason: string
{
    case StatusNotApproved = 'status_not_approved';
    case ReviewExpired = 'review_expired';
    case HostNotAllowed = 'host_not_allowed';
    case PathForbidden = 'path_forbidden';
    case PathNotAllowed = 'path_not_allowed';
    case SourceDisabled = 'source_disabled';
    case RateLimited = 'rate_limited';
    case ConcurrencyLimited = 'concurrency_limited';
    case MethodNotAllowed = 'method_not_allowed';
    case UnsafeUrl = 'unsafe_url';
    case OutsidePollingWindow = 'outside_polling_window';
    case CircuitOpen = 'circuit_open';

    /**
     * Throttling denials and a closed polling window clear by themselves;
     * every other denial lasts until the policy, the source switch or the URL
     * changes.
     */
    public function isTransient(): bool
    {
        return $this === self::RateLimited
            || $this === self::ConcurrencyLimited
            || $this === self::OutsidePollingWindow;
    }

    /**
     * The denial is about one URL (its method, host or path), not about the
     * source: other requests of the same source may still be allowed.
     */
    public function concernsOneUrl(): bool
    {
        return $this === self::HostNotAllowed
            || $this === self::PathForbidden
            || $this === self::PathNotAllowed
            || $this === self::MethodNotAllowed
            || $this === self::UnsafeUrl;
    }
}
