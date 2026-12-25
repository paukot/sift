<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\SavedAnswer;

/**
 * Persistence of saved answers, scoped by user.
 */
interface SavedAnswerRepository
{
    public function find(string $userId, string $id): ?SavedAnswer;

    /**
     * @return list<SavedAnswer> by label
     */
    public function allOfUser(string $userId): array;

    /**
     * Adds an answer, or replaces the one with its id.
     */
    public function save(SavedAnswer $answer): void;

    public function delete(string $userId, string $id): void;
}
