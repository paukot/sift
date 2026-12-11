<?php

namespace App\Modules\Ingestion\Application;

/**
 * Mutable tally of one poll attempt, owned by RunSourcePoll. Retried attempts
 * start from zero: Phase 1 persists no listings, so nothing from a failed
 * attempt is worth keeping beyond its recorded errors.
 */
final class PollProgress
{
    public int $pages = 0;

    public int $discovered = 0;

    public int $fetched = 0;

    public int $normalized = 0;

    public int $invalid = 0;

    public bool $truncated = false;

    /**
     * @return array<string, scalar|null>
     */
    public function metrics(int $durationMilliseconds): array
    {
        return [
            'pages' => $this->pages,
            'fetched' => $this->fetched,
            'normalized' => $this->normalized,
            'invalid' => $this->invalid,
            'truncated' => $this->truncated,
            'duration_ms' => $durationMilliseconds,
        ];
    }
}
