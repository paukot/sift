<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\BlockedEmployer;
use DateTimeImmutable;

/**
 * The companies a user has blocked. Other modules read it to leave those
 * companies out of what the user sees and is told about.
 */
interface BlockedEmployers
{
    /**
     * The stored employers the user has blocked, matched by normalized name.
     * A block whose company has never been seen has no entry.
     *
     * @return array<string, string> block id keyed by employer id
     */
    public function blockIdsByEmployerId(string $userId): array;

    /**
     * @return list<BlockedEmployer> newest first
     */
    public function ofUser(string $userId): array;

    /**
     * Blocking a name that is already blocked keeps one block. A new reason
     * replaces the old one; an empty reason keeps it.
     */
    public function block(
        string $tenantId,
        string $userId,
        ?string $employerId,
        string $normalizedName,
        string $displayName,
        ?string $reason,
        DateTimeImmutable $at,
    ): BlockedEmployer;

    /**
     * @return string|null the company that is no longer blocked, or null when the user has no such block
     */
    public function unblock(string $userId, string $blockId): ?string;
}
