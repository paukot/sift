<?php

namespace App\Modules\Sources\Application;

use Illuminate\Support\Facades\Cache;

/**
 * Counts the detail pages of one source that were refused in a row (401, 403
 * or a challenge page). One refused page says little: boards answer 403 for a
 * single removed or protected offer. Several in a row, with no page read in
 * between, mean the source is refusing us. The count expires by itself, so
 * blocks that are hours apart never add up.
 */
final class AccessBlockStreak
{
    private const TTL_SECONDS = 21600;

    /**
     * Count one refused page.
     *
     * @return int The streak including this page.
     */
    public function hit(string $sourceCode): int
    {
        $key = $this->key($sourceCode);
        Cache::add($key, 0, self::TTL_SECONDS);

        return (int) Cache::increment($key);
    }

    /**
     * A page was read, or the source was paused: the streak is over.
     */
    public function clear(string $sourceCode): void
    {
        Cache::forget($this->key($sourceCode));
    }

    private function key(string $sourceCode): string
    {
        return 'sources:access-blocks:'.$sourceCode;
    }
}
