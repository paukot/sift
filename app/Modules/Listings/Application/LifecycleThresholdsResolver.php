<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Domain\LifecycleThresholds;
use Illuminate\Contracts\Config\Repository;

/**
 * Reads the lifecycle thresholds from config/sift.php: the defaults under
 * `sift.lifecycle` and optional per-source overrides under
 * `sift.lifecycle.sources.<source code>`. An override may set one of the two
 * numbers; the other falls back to the default. Invalid numbers throw, so a
 * misconfiguration is loud instead of silently removing listings.
 */
final readonly class LifecycleThresholdsResolver
{
    public function __construct(private Repository $config) {}

    public function forSource(string $sourceCode): LifecycleThresholds
    {
        $staleAfter = $this->config->integer('sift.lifecycle.stale_after', LifecycleThresholds::DEFAULT_STALE_AFTER);
        $removedAfter = $this->config->integer('sift.lifecycle.removed_after', LifecycleThresholds::DEFAULT_REMOVED_AFTER);

        /** @var array<string, int|string>|null $override */
        $override = $this->config->get('sift.lifecycle.sources.'.$sourceCode);

        if (is_array($override)) {
            $staleAfter = (int) ($override['stale_after'] ?? $staleAfter);
            $removedAfter = (int) ($override['removed_after'] ?? $removedAfter);
        }

        return new LifecycleThresholds($staleAfter, $removedAfter);
    }
}
