<?php

namespace App\Modules\Workflow\Domain;

use DomainException;

final class InvalidJobTransition extends DomainException
{
    public static function between(JobStatus $from, JobStatus $to): self
    {
        if ($from->isHolding()) {
            return new self("A vacancy that is {$from->value} cannot become {$to->value}; restore it first.");
        }

        return new self("A vacancy that is {$from->value} cannot become {$to->value}.");
    }

    public static function notUndoable(JobStatus $from): self
    {
        return new self("A move to {$from->value} cannot be undone.");
    }

    public static function notRestorable(JobStatus $from): self
    {
        return new self("A vacancy that is {$from->value} is not dismissed or archived, so there is nothing to restore.");
    }
}
