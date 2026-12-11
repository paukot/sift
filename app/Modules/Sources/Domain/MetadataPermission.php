<?php

namespace App\Modules\Sources\Domain;

/**
 * Whether one metadata field may be stored (docs/02, section 4).
 */
enum MetadataPermission: string
{
    case Allowed = 'allowed';
    case Denied = 'denied';
    case PendingReview = 'pending_review';
}
