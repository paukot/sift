<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Domain\ExternalApplication;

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

    public function add(ExternalApplication $application): void;

    public function update(ExternalApplication $application): void;

    /**
     * @return bool whether an application of this user was removed
     */
    public function delete(string $userId, string $id): bool;
}
