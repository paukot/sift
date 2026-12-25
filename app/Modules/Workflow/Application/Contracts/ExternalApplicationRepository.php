<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Domain\ExternalApplication;
use DateTimeImmutable;

/**
 * Persistence of hand-entered applications, scoped by user.
 */
interface ExternalApplicationRepository
{
    public function find(string $userId, string $id): ?ExternalApplication;

    /**
     * @return list<ExternalApplication> oldest first
     */
    public function allOfUser(string $userId): array;

    /**
     * Applications with a follow-up date up to and including the given day,
     * leaving out the rejected and withdrawn ones.
     *
     * @return list<ExternalApplication> earliest date first
     */
    public function followUpsUntil(string $userId, DateTimeImmutable $day): array;

    /**
     * @return array<string, int> number of applications by stage value
     */
    public function countByStatus(string $userId): array;

    public function add(ExternalApplication $application): void;

    public function update(ExternalApplication $application): void;

    /**
     * @return bool whether an application of this user was removed
     */
    public function delete(string $userId, string $id): bool;
}
