<?php

namespace App\Modules\Sources\Application;

use Illuminate\Contracts\Cache\Lock;

/**
 * One held unit of a source's concurrency allowance. Release it in a finally block.
 */
final class ConcurrencySlot
{
    private bool $released = false;

    public function __construct(private readonly Lock $lock) {}

    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        $this->lock->release();
    }
}
