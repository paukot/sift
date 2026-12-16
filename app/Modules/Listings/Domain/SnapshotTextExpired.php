<?php

namespace App\Modules\Listings\Domain;

/**
 * The text of these snapshots passed retention and was deleted. Anything
 * derived from it must go too (docs/05, section 13).
 */
final readonly class SnapshotTextExpired
{
    /**
     * @param  list<string>  $snapshotIds
     */
    public function __construct(public array $snapshotIds) {}
}
