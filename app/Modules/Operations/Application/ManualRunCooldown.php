<?php

namespace App\Modules\Operations\Application;

use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * The pause between two "Run now" clicks for one source. Because such a run
 * may ignore the polling window, this is what keeps it from being repeated
 * without end. Scheduled polls neither start nor are held by it.
 */
final readonly class ManualRunCooldown
{
    public function __construct(
        private Cache $cache,
        private Config $config,
        private Clock $clock,
    ) {}

    /**
     * When the source may be run again; null when it may be run now.
     */
    public function availableAt(string $sourceCode): ?DateTimeImmutable
    {
        $until = $this->cache->get($this->key($sourceCode));

        // Redis hands a stored number back as a string.
        if (! is_numeric($until) || (int) $until <= $this->clock->now()->getTimestamp()) {
            return null;
        }

        return new DateTimeImmutable('@'.(int) $until);
    }

    /**
     * Start the pause. False when one is already running, so two clicks that
     * arrive together queue one run.
     */
    public function claim(string $sourceCode): bool
    {
        if ($this->availableAt($sourceCode) !== null) {
            return false;
        }

        $seconds = max(1, $this->config->get('sift.schedule.manual_cooldown_seconds', 600));
        $until = $this->clock->now()->getTimestamp() + $seconds;

        if ($this->cache->add($this->key($sourceCode), $until, $seconds)) {
            return true;
        }

        // Either another click got there first, or an entry outlived its own time (the cache expires on its own clock).
        $taken = $this->cache->get($this->key($sourceCode));

        if (is_numeric($taken) && (int) $taken > $this->clock->now()->getTimestamp()) {
            return false;
        }

        $this->cache->put($this->key($sourceCode), $until, $seconds);

        return true;
    }

    private function key(string $sourceCode): string
    {
        return 'sources:manual-run-cooldown:'.$sourceCode;
    }
}
