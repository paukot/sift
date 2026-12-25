<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\Cv;
use App\Modules\Workflow\Application\Data\CvFile;
use App\Modules\Workflow\Application\Data\CvResult;
use DateTimeImmutable;

/**
 * Persistence of CV versions and their files, scoped by user.
 */
interface CvRepository
{
    public function find(string $userId, string $id): ?Cv;

    /**
     * @return list<Cv> by name
     */
    public function allOfUser(string $userId): array;

    /**
     * Adds a CV, or replaces the one with its id. The stored file changes only when one is given.
     */
    public function save(Cv $cv, ?CvFile $file): void;

    public function delete(string $userId, string $id): void;

    public function file(string $userId, string $id): ?CvFile;

    /**
     * Whether any application of the user names it.
     */
    public function isUsed(string $userId, string $id): bool;

    public function markUsed(string $userId, string $id, DateTimeImmutable $at): void;

    /**
     * @return list<CvResult> only the CVs that were sent, the most sent first
     */
    public function results(string $userId): array;
}
