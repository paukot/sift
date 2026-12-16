<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\JobNote;
use App\Modules\Workflow\Domain\NoteText;
use DateTimeImmutable;

/**
 * Persistence of private notes, scoped by user.
 */
interface JobNoteRepository
{
    public function add(string $userId, string $clusterId, NoteText $text, DateTimeImmutable $at): JobNote;

    /**
     * @return bool whether a note of this user was removed
     */
    public function remove(string $userId, string $noteId): bool;

    /**
     * @return list<JobNote> newest first
     */
    public function ofCluster(string $userId, string $clusterId): array;

    /**
     * @param  list<string>  $clusterIds
     * @return array<string, string> the text of the newest note by cluster id
     */
    public function latestByCluster(string $userId, array $clusterIds): array;

    /**
     * @return list<JobNote> oldest first
     */
    public function allOfUser(string $userId): array;

    public function moveCluster(string $userId, string $fromClusterId, string $toClusterId): void;
}
