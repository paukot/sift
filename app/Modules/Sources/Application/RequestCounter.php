<?php

namespace App\Modules\Sources\Application;

/**
 * Counts the requests an adapter attempted during one run. Requests the gate
 * refused are not counted, because nothing was sent.
 */
final class RequestCounter
{
    private int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function count(): int
    {
        return $this->count;
    }
}
