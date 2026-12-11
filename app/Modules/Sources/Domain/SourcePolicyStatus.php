<?php

namespace App\Modules\Sources\Domain;

/**
 * Review status of a source policy (docs/02, section 4).
 */
enum SourcePolicyStatus: string
{
    case Unreviewed = 'UNREVIEWED';
    case Reviewing = 'REVIEWING';
    case Approved = 'APPROVED';
    case Restricted = 'RESTRICTED';
    case Suspended = 'SUSPENDED';
    case Revoked = 'REVOKED';

    /**
     * Only APPROVED and RESTRICTED policies may cause network requests. The
     * other statuses mean fixture or manual research only, or no collection.
     */
    public function allowsNetworkAccess(): bool
    {
        return match ($this) {
            self::Approved, self::Restricted => true,
            self::Unreviewed, self::Reviewing, self::Suspended, self::Revoked => false,
        };
    }
}
