<?php

namespace App\Modules\Listings\Domain;

/**
 * What recording one observation did. Precedence when several apply: created,
 * then changed (a new snapshot, even when the listing also came back), then
 * reactivated (same content, but the listing was stale or removed), then
 * unchanged (observation only).
 */
enum ObservationOutcome: string
{
    case Created = 'created';
    case Changed = 'changed';
    case Unchanged = 'unchanged';
    case Reactivated = 'reactivated';
}
