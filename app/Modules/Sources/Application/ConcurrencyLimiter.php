<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Domain\SourcePolicy;
use Illuminate\Support\Facades\Cache;

/**
 * Enforces a policy's max_concurrency with one cache lock per slot. Locks carry
 * a time limit, so a crashed worker cannot hold a slot forever.
 */
final class ConcurrencyLimiter
{
    /**
     * @return ConcurrencySlot|null Null when every slot is taken.
     */
    public function acquire(SourcePolicy $policy, int $holdSeconds): ?ConcurrencySlot
    {
        for ($slot = 0; $slot < $policy->terms->maxConcurrency; $slot++) {
            $lock = Cache::lock('sources:concurrency:'.$policy->sourceCode.':'.$slot, $holdSeconds);

            if ($lock->get()) {
                return new ConcurrencySlot($lock);
            }
        }

        return null;
    }
}
