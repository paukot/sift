<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Data\CommittedListing;
use App\Modules\Listings\Application\Data\RecordedObservation;

/**
 * Tally of one run's discovery, owned by RunSourcePoll and advanced by
 * DiscoverSource. It only ever holds what has been COMMITTED: DiscoverSource
 * works on a copy while it processes a page and adopts it after the page's
 * transaction commits, so a failed page changes nothing here.
 *
 * It is stored in the discovery cursor after each page (toState/restore), so a
 * retry of the same run continues the tallies instead of starting from zero.
 *
 * - `pages`: discovery pages committed.
 * - `discovered`: references the pages returned, in scope or not.
 * - `fetched`: in-scope references an inline source committed or failed to
 *   (this is what the per-run listing limit bounds).
 * - `normalized`: of those, the ones that became a canonical observation.
 * - `invalid`: references that were rejected (invalid data, identity conflict).
 * - `created`/`changed`/`unchanged`: observation outcomes, replays excluded;
 *   a bare discovery sighting of a tracked listing counts as unchanged.
 * - `reactivated`: stale or removed listings seen again.
 * - `skippedOutOfScope`: references dropped or flagged as out of scope.
 * - `truncated`: discovery stopped on a page or listing budget.
 * - `finished`: discovery reached its last page.
 * - `startedFromInitial`: this run's pass began at the first page. Only such a
 *   pass can be a complete picture of the source.
 */
final class PollProgress
{
    /**
     * Requests the run made in earlier attempts. It is bookkeeping of the
     * current attempt, not part of the stored tallies.
     */
    public int $requestsBefore = 0;

    public int $bytesBefore = 0;

    public int $pages = 0;

    public int $discovered = 0;

    public int $fetched = 0;

    public int $normalized = 0;

    public int $invalid = 0;

    public int $parseFailures = 0;

    public int $quarantined = 0;

    public int $created = 0;

    public int $changed = 0;

    public int $unchanged = 0;

    public int $reactivated = 0;

    public int $skippedOutOfScope = 0;

    public bool $truncated = false;

    public bool $finished = false;

    public bool $startedFromInitial = true;

    private const COUNTERS = [
        'pages', 'discovered', 'fetched', 'normalized', 'invalid', 'parseFailures', 'quarantined', 'created', 'changed', 'unchanged', 'reactivated', 'skippedOutOfScope',
    ];

    /**
     * @param  array<string, int|bool>  $state
     */
    public static function restore(array $state): self
    {
        $progress = new self;

        foreach (self::COUNTERS as $counter) {
            $value = $state[$counter] ?? 0;
            $progress->{$counter} = is_int($value) ? max(0, $value) : 0;
        }

        $progress->truncated = ($state['truncated'] ?? false) === true;
        $progress->finished = ($state['finished'] ?? false) === true;
        $progress->startedFromInitial = ($state['startedFromInitial'] ?? true) === true;

        return $progress;
    }

    /**
     * @return array<string, int|bool>
     */
    public function toState(): array
    {
        $state = [];

        foreach (self::COUNTERS as $counter) {
            $state[$counter] = $this->{$counter};
        }

        return $state + [
            'truncated' => $this->truncated,
            'finished' => $this->finished,
            'startedFromInitial' => $this->startedFromInitial,
        ];
    }

    /**
     * Take over every value of another tally.
     */
    public function adopt(self $other): void
    {
        foreach ($other->toState() as $name => $value) {
            $this->{$name} = $value;
        }
    }

    public function countCommitted(CommittedListing $committed): void
    {
        if ($committed->replayed) {
            return;
        }

        $this->normalized++;
        $this->countOutcome($committed->outcome->value, $committed->reactivated);
    }

    /**
     * A discovery sighting of a tracked listing that was not re-read.
     */
    public function countPresence(RecordedObservation $presence): void
    {
        if ($presence->replayed) {
            return;
        }

        $this->unchanged++;

        if ($presence->reactivated) {
            $this->reactivated++;
        }
    }

    /**
     * Whether the pass saw the whole source from its first page to its last,
     * without hitting a budget. Lifecycle may only trust such a pass.
     */
    public function discoveryComplete(): bool
    {
        return $this->finished && ! $this->truncated && $this->startedFromInitial;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function metrics(int $durationMilliseconds, int $bytesDownloaded = 0): array
    {
        return [
            'pages' => $this->pages,
            'fetched' => $this->fetched,
            'normalized' => $this->normalized,
            'invalid' => $this->invalid,
            'parse_failures' => $this->parseFailures,
            'quarantined' => $this->quarantined,
            'skipped_out_of_scope' => $this->skippedOutOfScope,
            'reactivated' => $this->reactivated,
            'truncated' => $this->truncated,
            'discovery_finished' => $this->finished,
            'discovery_complete' => $this->discoveryComplete(),
            'started_from_initial' => $this->startedFromInitial,
            'bytes_downloaded' => $bytesDownloaded,
            'duration_ms' => $durationMilliseconds,
        ];
    }

    private function countOutcome(string $outcome, bool $reactivated): void
    {
        match ($outcome) {
            'created' => $this->created++,
            'changed' => $this->changed++,
            default => $this->unchanged++,
        };

        if ($reactivated) {
            $this->reactivated++;
        }
    }
}
