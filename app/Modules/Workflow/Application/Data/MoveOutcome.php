<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeImmutable;

/**
 * What a status change did besides changing the status.
 */
final readonly class MoveOutcome
{
    /**
     * @param  bool  $isUndoable  whether the move can be taken back with UndoLastMoves
     * @param  DateTimeImmutable|null  $followUpSetOn  the follow-up it set on its own
     */
    public function __construct(
        public bool $isUndoable,
        public ?DateTimeImmutable $followUpSetOn = null,
    ) {}
}
