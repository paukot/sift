<?php

namespace App\Modules\Sources\Application;

use Closure;

/**
 * Counts the requests an adapter attempted during one run. Requests the gate
 * refused are not counted, because nothing was sent.
 */
final class RequestCounter
{
    private int $count = 0;

    private int $bytes = 0;

    private ?Closure $observer = null;

    /**
     * Call the observer after every counted request, so the count can be stored
     * while the run is still going and survives a crash or a timeout.
     *
     * @param  Closure(): void  $observer
     */
    public function afterEachRequest(Closure $observer): void
    {
        $this->observer = $observer;
    }

    public function increment(): void
    {
        $this->count++;

        if ($this->observer !== null) {
            ($this->observer)();
        }
    }

    public function addBytes(int $bytes): void
    {
        $this->bytes += max(0, $bytes);
    }

    public function count(): int
    {
        return $this->count;
    }

    public function bytes(): int
    {
        return $this->bytes;
    }
}
