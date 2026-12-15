<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\NewEvaluation;

/**
 * Persistence of evaluations. There is deliberately no update and no delete:
 * an evaluation is history, and the database refuses both as well.
 */
interface EvaluationRepository
{
    public function exists(string $inputHash): bool;

    /**
     * Writes the evaluation unless one with the same input hash exists.
     *
     * @return bool true when a row was written, false when it already existed
     */
    public function insertIfAbsent(NewEvaluation $evaluation): bool;
}
